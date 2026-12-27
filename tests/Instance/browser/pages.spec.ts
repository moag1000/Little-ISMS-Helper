import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';

/**
 * Browser probe of the test instance: for ten core pages and a set of roles, in light and in dark,
 *  - axe WCAG 2.2 AA, which includes the contrast of every element as rendered (not the token arithmetic of
 *    gate 103);
 *  - the page answers < 400 and the role is not thrown to the login or an error page;
 *  - the number of database statements of the page (X-Query-Count, sent by the instance environment), with
 *    a budget: "Mein Tag" per role first — the target of the load package is at most 60.
 *
 * Output: var/instance/results/browser.json (violations, query counts) — read by tests/Instance/bin/report.php.
 * Accounts: var/instance/accounts.json (written by `instance:seed`).
 */

const OUT = resolve(__dirname, '..', '..', '..', 'var', 'instance');
// PAGES_SHARD="k/n": this process walks the accounts with index % n === k-1 (and the anonymous pages only in shard 1) and
// writes browser.<k>.json; bin/merge-browser.php adds the parts up. Without it: all accounts, browser.json (unchanged).
const SHARD = /^(\d+)\/(\d+)$/.exec(process.env.PAGES_SHARD ?? '');
const SHARD_INDEX = SHARD ? Number(SHARD[1]) - 1 : 0;
const SHARD_COUNT = SHARD ? Number(SHARD[2]) : 1;
const RESULT = resolve(OUT, 'results', SHARD ? `browser.${SHARD_INDEX + 1}.json` : 'browser.json');
const accounts: Array<{ tenant: string; slug: string; role: string; email: string; password: string }> = JSON.parse(
    readFileSync(resolve(OUT, 'accounts.json'), 'utf8'),
);

/**
 * The page list lives in pages.json (W14; W15 widens it). What the run must have visited is computed from it:
 * accounts × pages × roles, with {Class} resolved to the first record of that entity in the holding.
 */
type PageSpec = { key: string; path: string; kind: string; roles: string[] | 'all'; axeAnyStatus?: boolean; anonymous?: boolean; axeRoles?: 'all' };
const PAGES: PageSpec[] = JSON.parse(readFileSync(resolve(__dirname, 'pages.json'), 'utf8')).pages;
const records: { classes: Record<string, Record<string, { first: number | null }>> } = JSON.parse(
    readFileSync(resolve(OUT, 'records.json'), 'utf8'),
);
const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

/** {Class} → id of the first record of the holding; null when the entity has none (page skipped, counted). */
function resolvePath(path: string): string | null {
    let missing = false;
    const out = path.replace(/\{([A-Za-z]+)\}/g, (_m, cls: string) => {
        const id = records.classes[cls]?.holding?.first;
        if (id == null) {
            missing = true;
        }
        return String(id);
    });
    return missing ? null : out;
}

const holding = accounts.filter((a) => a.tenant === 'holding').filter((_a, i) => i % SHARD_COUNT === SHARD_INDEX);
const wants = (page: PageSpec, slug: string): boolean => page.roles === 'all' || page.roles.includes(slug);
/** What a complete run visits: every (role, page) pair of the list whose path resolves, plus the anonymous pages. */
const EXPECTED = {
    pages:
        PAGES.filter((p) => !p.anonymous && resolvePath(p.path) !== null).reduce((n, p) => n + holding.filter((a) => wants(p, a.slug)).length, 0) +
        (SHARD_INDEX === 0 ? PAGES.filter((p) => p.anonymous).length : 0),
    skipped: PAGES.filter((p) => !p.anonymous && resolvePath(p.path) === null).length,
};
/** Ratchet file: statements per page and the axe findings already known (tests/Instance/budgets.json). */
const budgets: { statementsPerPage: Record<string, number>; axeKnown: string[]; reflowKnown?: string[]; rawWordsKnown?: string[] } = JSON.parse(
    readFileSync(resolve(__dirname, '..', 'budgets.json'), 'utf8'),
);
const BUDGET = budgets.statementsPerPage;
const KNOWN = new Set(budgets.axeKnown);
/**
 * Words the user must never read as stored: a translation key that did not translate (`risk.status.in_treatment`),
 * a stored value (`in_progress`, `security_incident`) or a status word in English (`reported`). The check reads the
 * visible text of every page (not code, pre, kbd, scripts) and flags what looks like a key or a snake_case value or is
 * one of the status words of translations/status_words.en.yaml. `rawWordsKnown` lists what is on purpose or still
 * open (ratchet: remove when fixed, never add without a reason).
 */
const STATUS_WORDS = new Set(
    [...readFileSync(resolve(__dirname, '..', '..', '..', 'translations', 'status_words.de.yaml'), 'utf8').matchAll(/^ {4}([a-z_]+):/gm)].map((m) => m[1]),
);
const RAW_KNOWN = new Set(budgets.rawWordsKnown ?? []);
/** Pages known to scroll sideways at 320 px (WCAG 1.4.10), `page` keys — W15 removes them, never adds. */
const REFLOW_KNOWN = new Set(budgets.reflowKnown ?? []);
const REFLOW_WIDTH = 320;

type Finding = { page: string; role: string; theme: string; rule: string; impact: string; nodes: number; help: string; where: string[] };
const state: { rawWords: Array<{ page: string; role: string; word: string }>; findings: Finding[]; queries: Record<string, Record<string, number>>; problems: string[]; checked: number; axeRuns: number; reflowRuns: number; axeSkipped: number; loadMs: number; axeMs: number; reflow: Array<{ page: string; role: string; overflow: number; culprits: string[] }> } = {
    rawWords: [],
    findings: [],
    queries: {},
    problems: [],
    checked: 0,
    axeRuns: 0,
    reflowRuns: 0,
    axeSkipped: 0,
    loadMs: 0,
    axeMs: 0,
    reflow: [],
};

function save(): void {
    mkdirSync(resolve(OUT, 'results'), { recursive: true });
    const failures = [
        ...state.problems,
        ...state.findings
            .filter((f) => !KNOWN.has(`${f.page}:${f.rule}`))
            .map((f) => `NEW axe ${f.impact} ${f.rule} × ${f.nodes} on ${f.page} as ${f.role} (${f.theme}): ${f.help} — ${f.where.join(' | ')}`),
        ...state.reflow
            .filter((f) => !REFLOW_KNOWN.has(f.page))
            .map((f) => `NEW reflow: ${f.page} as ${f.role} scrolls sideways at ${REFLOW_WIDTH} px by ${f.overflow} px (${f.culprits.join(', ')})`),
        ...state.rawWords
            .filter((f) => !RAW_KNOWN.has(f.word))
            .map((f) => `NEW raw word "${f.word}" on ${f.page} as ${f.role}: a key, a stored value or an English status word is shown to the user`),
        ...Object.entries(state.queries).flatMap(([page, perRole]) =>
            Object.entries(perRole)
                .filter(([, n]) => n > (BUDGET[page] ?? BUDGET.default))
                .map(([role, n]) => `${n} statements on ${page} as ${role} (budget ${BUDGET[page] ?? BUDGET.default})`),
        ),
    ];
    const myDay = Object.values(state.queries['my-day'] ?? {});
    const dashboard = Object.values(state.queries['dashboard'] ?? {});
    const compliance = Object.values(state.queries['compliance'] ?? {});
    writeFileSync(
        RESULT,
        JSON.stringify(
            {
                probe: 'browser',
                // What a complete run reaches, from pages.json and the accounts — not from the last result (W14, F-A1).
                expect: { pagesChecked: EXPECTED.pages },
                ok: failures.length === 0,
                failures: failures.slice(0, 200),
                failureCount: failures.length,
                numbers: {
                    pagesChecked: state.checked,
                    axeRuns: state.axeRuns,
                    reflowRuns: state.reflowRuns,
                    axeSkippedRoles: state.axeSkipped, loadSeconds: Math.round(state.loadMs / 1000), axeSeconds: Math.round(state.axeMs / 1000),
                    reflowFindings: state.reflow.length,
                    pagesListed: PAGES.length,
                    pagesSkippedNoRecord: EXPECTED.skipped,
                    rawWordFindings: state.rawWords.length,
                    axeFindings: state.findings.length,
                    axeNewFindings: state.findings.filter((f) => !KNOWN.has(`${f.page}:${f.rule}`)).length,
                    myDayQueriesMax: myDay.length ? Math.max(...myDay) : 0,
                    myDayQueriesMin: myDay.length ? Math.min(...myDay) : 0,
                    dashboardQueriesMax: dashboard.length ? Math.max(...dashboard) : 0,
                    dashboardQueriesMin: dashboard.length ? Math.min(...dashboard) : 0,
                    complianceQueriesMax: compliance.length ? Math.max(...compliance) : 0,
                    complianceQueriesMin: compliance.length ? Math.min(...compliance) : 0,
                },
                matrix: { queries: state.queries },
                axe: state.findings,
                reflow: state.reflow,
            },
            null,
            2,
        ),
    );
}

async function login(page: Page, email: string, password: string): Promise<boolean> {
    await page.goto('/de/login', { waitUntil: 'domcontentloaded' });
    await page.fill('input[name="_username"]', email);
    await page.fill('input[name="_password"]', password);
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }).catch(() => null), page.click('button[type="submit"]')]);
    return !page.url().includes('/login') && !page.url().includes('/mfa');
}

async function setTheme(page: Page, theme: 'light' | 'dark'): Promise<void> {
    // The aurora-mode controller reads data-theme on <html>; set before axe looks at the computed colours.
    await page.evaluate((t) => {
        document.documentElement.setAttribute('data-theme', t);
        try {
            localStorage.setItem('aurora-mode', t);
        } catch {
            /* storage may be blocked */
        }
    }, theme);
    await page.emulateMedia({ colorScheme: theme });
    // Components fade colour changes (`transition: color`): axe would measure the colours halfway between the
    // two themes (light text on a dark surface) and report contrast no one sees. Settle first, then measure.
    await page.addStyleTag({ content: '*,*::before,*::after{transition:none!important;animation:none!important}' });
    await page.waitForTimeout(150);
}

test.describe.configure({ mode: 'serial' });
// One test per account visits every page of its roles in two themes: minutes, not the default two.
test.setTimeout(900_000);
test.afterAll(() => save());
// Partial results survive a cut-off run: the file is rewritten after every account (the coverage check turns a short run red).
test.afterEach(() => save());

/**
 * Reflow (WCAG 1.4.10): at 320 px the page must not scroll sideways. Tables and code blocks may scroll inside their own
 * container (that is fine); what counts is the document itself. Culprits: elements whose right edge is past the
 * viewport and that sit in no scrolling ancestor.
 */
async function reflow(page: Page, target: PageSpec, slug: string): Promise<void> {
    await page.setViewportSize({ width: REFLOW_WIDTH, height: 640 });
    await page.waitForTimeout(250);
    const result = await page.evaluate((width) => {
        const root = document.documentElement;
        const overflow = Math.max(root.scrollWidth, document.body.scrollWidth) - width;
        const inScroller = (el: Element): boolean => {
            for (let p: Element | null = el; p && p !== document.body; p = p.parentElement) {
                const style = getComputedStyle(p);
                // off-canvas drawers and flyouts are fixed to the viewport and never widen the document
                const o = p === el ? 'visible' : style.overflowX;
                if (style.position === 'fixed' || o === 'auto' || o === 'scroll' || o === 'hidden' || o === 'clip') {
                    return true;
                }
            }
            return false;
        };
        const culprits: string[] = [];
        if (overflow > 1) {
            for (const el of Array.from(document.body.querySelectorAll('*'))) {
                const r = el.getBoundingClientRect();
                if (r.width > 0 && r.right > width + 1 && !inScroller(el)) {
                    culprits.push(`${el.tagName.toLowerCase()}${el.id ? '#' + el.id : ''}.${String(el.getAttribute('class') ?? '').split(/\s+/)[0]}`);
                    if (culprits.length >= 3) {
                        break;
                    }
                }
            }
        }
        return { overflow, culprits };
    }, REFLOW_WIDTH);
    state.reflowRuns += 1;
    if (result.overflow > 1) {
        state.reflow.push({ page: target.key, role: slug, overflow: result.overflow, culprits: result.culprits });
    }
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.waitForTimeout(100);
}

/**
 * Every role loads every page (status, bounce to the login, statements per page: the rights and the load differ per role).
 * Axe and reflow judge markup, colours and layout, which differ per role only where the page itself differs: the persona
 * pages (`axeRoles: "all"` in pages.json) run for every role, all others for the roles below — one per rights level.
 * Measured in the first run with all 16 roles: dedupe by markup hash saved 20 of 360 runs, so it is a fixed list now.
 */
const AXE_ROLES = ['user', 'auditor', 'manager', 'admin', 'super-admin'];
const axeFor = (page: PageSpec, slug: string): boolean => (page.axeRoles === 'all' ? true : AXE_ROLES.includes(slug) || slug === 'anonymous');

/** Visible text nodes outside code-like elements; seeded random strings (c + 16 hex) are data, not words. */
async function rawWords(page: Page, target: PageSpec, slug: string): Promise<void> {
    const texts = await page.evaluate(() => {
        const skip = 'code,pre,kbd,samp,script,style,noscript,template,textarea,svg';
        const out = new Set<string>();
        const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        for (let n = walker.nextNode(); n; n = walker.nextNode()) {
            const el = n.parentElement;
            if (!el || el.closest(skip)) {
                continue;
            }
            const t = (n.textContent ?? '').trim().replace(/\s+/g, ' ');
            if (t !== '' && t.length <= 120) {
                out.add(t);
            }
        }
        return Array.from(out);
    });
    const seen = new Set<string>();
    for (const t of texts) {
        if (/^c[0-9a-f]{12,}$/.test(t) || /\.c[0-9a-f]{8,}$/.test(t) || /\.(com|de|org|php|js|css|html|json|yaml|xml|csv)$/.test(t)) {
            continue;
        }
        // A version number ("v1.0" of a policy) is data, not a key: only "v" + digits + dots is exempt.
        const rawKey = /^[a-z][a-z0-9_]*(\.[a-z0-9_]+)+$/.test(t) && !/^v\d+(\.\d+)+$/.test(t);
        const snake = /^[a-z]+(_[a-z0-9]+)+$/.test(t);
        const word = STATUS_WORDS.has(t);
        if ((rawKey || snake || word) && !seen.has(t)) {
            seen.add(t);
            state.rawWords.push({ page: target.key, role: slug, word: t });
        }
    }
}

async function visit(page: Page, target: PageSpec, path: string, slug: string): Promise<void> {
    const t0 = Date.now();
    const response = await page.goto(path, { waitUntil: 'networkidle' });
    state.loadMs += Date.now() - t0;
    const status = response?.status() ?? 0;
    state.checked += 1;
    const count = Number(response?.headers()['x-query-count'] ?? NaN);
    if (!Number.isNaN(count)) {
        (state.queries[target.key] ??= {})[slug] = count;
    }
    // 403/404 are answers for pages the role may not have (the REST probe states the rights); a 5xx or a bounce to
    // the login is not — except for the pages that are error pages on purpose.
    const bounced = !target.anonymous && page.url().includes('/login');
    if (status >= 500 || bounced) {
        state.problems.push(`${path} as ${slug}: HTTP ${status}, ${page.url()}`);
        return;
    }
    if (status >= 400 && !target.axeAnyStatus) {
        return;
    }
    await rawWords(page, target, slug);
    if (!axeFor(target, slug)) {
        state.axeSkipped += 1;
        return;
    }
    const t1 = Date.now();
    await reflow(page, target, slug);
    for (const theme of ['light', 'dark'] as const) {
        await setTheme(page, theme);
        const result = await new AxeBuilder({ page }).withTags(TAGS).analyze();
        state.axeRuns += 1;
        for (const v of result.violations) {
            // Where it is: selector, the measured colours and the element's start tag — a finding without a place cannot be fixed from the log.
            const where = v.nodes.slice(0, 3).map((n) => {
                const d = (n.any[0]?.data ?? {}) as { fgColor?: string; bgColor?: string; contrastRatio?: number };
                return `${n.target.join(' ')} ${d.fgColor ?? ''} on ${d.bgColor ?? ''} ${d.contrastRatio ?? ''} ${(n.html ?? '').slice(0, 90)}`.trim();
            });
            state.findings.push({ page: target.key, role: slug, theme, rule: v.id, impact: v.impact ?? '?', nodes: v.nodes.length, help: v.help, where });
        }
    }
    state.axeMs += Date.now() - t1;
}

for (const account of holding) {
    test(`pages as ${account.slug}`, async ({ page }) => {
        const signedIn = await login(page, account.email, account.password);
        if (!signedIn) {
            state.problems.push(`login failed for ${account.email} (landed on ${page.url()})`);
            return;
        }
        for (const target of PAGES.filter((p) => !p.anonymous && wants(p, account.slug))) {
            const path = resolvePath(target.path);
            if (path !== null) {
                await visit(page, target, path, account.slug);
            }
        }
        expect(true).toBe(true);
    });
}

test('pages without a login', async ({ page }) => {
    test.skip(SHARD_INDEX !== 0, 'anonymous pages run in shard 1 only');
    for (const target of PAGES.filter((p) => p.anonymous)) {
        await visit(page, target, target.path, 'anonymous');
    }
    expect(true).toBe(true);
});
