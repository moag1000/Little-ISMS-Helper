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

/** Ten core pages (same set as tests/E2e/specs/a11y-axe.spec.ts) */
const PAGES: ReadonlyArray<{ key: string; path: string }> = [
    { key: 'my-day', path: '/de/my-day' },
    { key: 'dashboard', path: '/de/dashboard' },
    { key: 'risks', path: '/de/risk' },
    { key: 'assets', path: '/de/asset' },
    { key: 'incidents', path: '/de/incident' },
    { key: 'soa', path: '/de/soa' },
    { key: 'documents', path: '/de/document' },
    { key: 'compliance', path: '/de/compliance' },
    { key: 'audit-log', path: '/de/admin/audit-log' },
    { key: 'controls', path: '/de/control' },
];

/** Axe runs for these (it is slow); My Day and the query count run for every role of the holding. */
const AXE_ROLES = ['admin', 'manager', 'auditor', 'user', 'top-mgmt', 'dpo'];
const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];
/** Ratchet file: statements per page and the axe findings already known (tests/Instance/budgets.json). */
const budgets: { statementsPerPage: Record<string, number>; axeKnown: string[] } = JSON.parse(
    readFileSync(resolve(__dirname, '..', 'budgets.json'), 'utf8'),
);
const BUDGET = budgets.statementsPerPage;
const KNOWN = new Set(budgets.axeKnown);

type Finding = { page: string; role: string; theme: string; rule: string; impact: string; nodes: number; help: string };
const state: { findings: Finding[]; queries: Record<string, Record<string, number>>; problems: string[]; checked: number } = {
    findings: [],
    queries: {},
    problems: [],
    checked: 0,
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
                ok: failures.length === 0,
                failures: failures.slice(0, 200),
                failureCount: failures.length,
                numbers: {
                    pagesChecked: state.checked,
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
test.afterAll(() => save());

for (const account of accounts.filter((a) => a.tenant === 'holding')) {
    test(`pages as ${account.slug}`, async ({ page }) => {
        const signedIn = await login(page, account.email, account.password);
        if (!signedIn) {
            state.problems.push(`login failed for ${account.email} (landed on ${page.url()})`);
            return;
        }
        const withAxe = AXE_ROLES.includes(account.slug);
        for (const target of PAGES) {
            if (!withAxe && target.key !== 'my-day') {
                continue;
            }
            const response = await page.goto(target.path, { waitUntil: 'networkidle' });
            const status = response?.status() ?? 0;
            state.checked += 1;
            const count = Number(response?.headers()['x-query-count'] ?? NaN);
            if (!Number.isNaN(count)) {
                (state.queries[target.key] ??= {})[account.slug] = count;
            }
            // 403 is an answer for a role without the right (reported by the REST/route probes); a 5xx or a bounce to login is not.
            if (status >= 500 || page.url().includes('/login')) {
                state.problems.push(`${target.path} as ${account.slug}: HTTP ${status}, ${page.url()}`);
                continue;
            }
            if (status >= 400 || !withAxe) {
                continue;
            }
            for (const theme of ['light', 'dark'] as const) {
                await setTheme(page, theme);
                const result = await new AxeBuilder({ page }).withTags(TAGS).analyze();
                for (const v of result.violations) {
                    state.findings.push({
                        page: target.key,
                        role: account.slug,
                        theme,
                        rule: v.id,
                        impact: v.impact ?? '?',
                        nodes: v.nodes.length,
                        help: v.help,
                    });
                }
            }
        }
        expect(true).toBe(true);
    });
}
