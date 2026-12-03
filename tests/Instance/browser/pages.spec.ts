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
const RESULT = resolve(OUT, 'results', 'browser.json');
const accounts: Array<{ tenant: string; slug: string; role: string; email: string; password: string }> = JSON.parse(
    readFileSync(resolve(OUT, 'accounts.json'), 'utf8'),
);

/**
 * The page list lives in pages.json (W14; W15 widens it). What the run must have visited is computed from it:
 * accounts × pages × roles, with {Class} resolved to the first record of that entity in the holding.
 */
type PageSpec = { key: string; path: string; kind: string; roles: string[] | 'all'; axeAnyStatus?: boolean; anonymous?: boolean };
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

const holding = accounts.filter((a) => a.tenant === 'holding');
const wants = (page: PageSpec, slug: string): boolean => page.roles === 'all' || page.roles.includes(slug);
/** What a complete run visits: every (role, page) pair of the list whose path resolves, plus the anonymous pages. */
const EXPECTED = {
    pages:
        PAGES.filter((p) => !p.anonymous && resolvePath(p.path) !== null).reduce((n, p) => n + holding.filter((a) => wants(p, a.slug)).length, 0) +
        PAGES.filter((p) => p.anonymous).length,
    skipped: PAGES.filter((p) => !p.anonymous && resolvePath(p.path) === null).length,
};
/** Ratchet file: statements per page and the axe findings already known (tests/Instance/budgets.json). */
const budgets: { statementsPerPage: Record<string, number>; axeKnown: string[] } = JSON.parse(
    readFileSync(resolve(__dirname, '..', 'budgets.json'), 'utf8'),
);
const BUDGET = budgets.statementsPerPage;
const KNOWN = new Set(budgets.axeKnown);

type Finding = { page: string; role: string; theme: string; rule: string; impact: string; nodes: number; help: string };
const state: { findings: Finding[]; queries: Record<string, Record<string, number>>; problems: string[]; checked: number; axeRuns: number } = {
    findings: [],
    queries: {},
    problems: [],
    checked: 0,
    axeRuns: 0,
};

function save(): void {
    mkdirSync(resolve(OUT, 'results'), { recursive: true });
    const failures = [
        ...state.problems,
        ...state.findings
            .filter((f) => !KNOWN.has(`${f.page}:${f.rule}`))
            .map((f) => `NEW axe ${f.impact} ${f.rule} × ${f.nodes} on ${f.page} as ${f.role} (${f.theme}): ${f.help}`),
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
                    pagesListed: PAGES.length,
                    pagesSkippedNoRecord: EXPECTED.skipped,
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

async function visit(page: Page, target: PageSpec, path: string, slug: string): Promise<void> {
    const response = await page.goto(path, { waitUntil: 'networkidle' });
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
    for (const theme of ['light', 'dark'] as const) {
        await setTheme(page, theme);
        const result = await new AxeBuilder({ page }).withTags(TAGS).analyze();
        state.axeRuns += 1;
        for (const v of result.violations) {
            state.findings.push({ page: target.key, role: slug, theme, rule: v.id, impact: v.impact ?? '?', nodes: v.nodes.length, help: v.help });
        }
    }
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
    for (const target of PAGES.filter((p) => p.anonymous)) {
        await visit(page, target, target.path, 'anonymous');
    }
    expect(true).toBe(true);
});
