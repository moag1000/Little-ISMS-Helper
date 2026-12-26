import { test, expect, type Page } from '@playwright/test';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';

/**
 * The path of one policy through the real instance, as a CISO and a member of the audience walk it: generate the
 * access policy with one action from what the organisation recorded, send it to review, approve it, then the
 * acknowledgement by a plain user. Measures what the pilot of the policy rework promised (thread N0–N6): at most
 * three actions until approved, no open placeholder, not longer than its budget (see LIMITS: DE, ISO only, whole text with norm table and annex), the
 * text readable over REST, the acknowledgement closes the user's inbox item. Output: var/instance/results/policy.json.
 */

const OUT = resolve(__dirname, '..', '..', '..', 'var', 'instance');
const accounts: Array<{ tenant: string; slug: string; email: string; password: string }> = JSON.parse(readFileSync(resolve(OUT, 'accounts.json'), 'utf8'));

// The budget is the measured length of this policy since the three former ones were merged into it (access, identities,
// authentication information; 2026-12-06, ISO-only text 1149 words + norm table 39 + annex 110 = 1311 on the test
// instance 1305). It was 814 for the access policy alone before the merge and was not read until the nightly run of
// 2026-12-25. The value may only fall; a text that grows past it needs a reason in the pull request, not a new number.
// 2026-12-26: 1335 on the instance (run of 2026-12-26), +30 since 1305: the sentence on privileged utility programs
// (+22 words, norm table row +3) closes the gap of control A.8.18, which no policy carried before the persona review of
// 2026-12-25 (finding 7); the rest is the exception wording and "spätestens nach" (net +5). Needed, so the budget
// follows: 1335 measured + 15 margin.
const LIMITS = { actions: 3, words: 1350 };
const problems: string[] = [];
const numbers: Record<string, number | string> = {};

test.afterAll(() => {
    mkdirSync(resolve(OUT, 'results'), { recursive: true });
    writeFileSync(
        resolve(OUT, 'results', 'policy.json'),
        JSON.stringify({ probe: 'policy', expect: { flowsWalked: 1 }, ok: problems.length === 0, failures: problems, failureCount: problems.length, numbers }, null, 2),
    );
});

async function login(page: Page, slug: string): Promise<void> {
    const account = accounts.find((a) => a.tenant === 'holding' && a.slug === slug);
    expect(account, `account ${slug}`).toBeTruthy();
    await page.context().clearCookies();
    await page.goto('/de/login', { waitUntil: 'domcontentloaded' });
    await page.fill('input[name="_username"]', account!.email);
    await page.fill('input[name="_password"]', account!.password);
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }).catch(() => null), page.click('button[type="submit"]')]);
}

/** One lifecycle step from the dropdown on the document page; false (with the server's answer) when it did not go through. */
async function transition(page: Page, name: string): Promise<boolean> {
    await page.click('[data-lifecycle-dropdown-target="trigger"]');
    const item = page.locator(`[data-lifecycle-dropdown-target="menu"] button[data-transition="${name}"]`);
    try {
        await item.waitFor({ state: 'visible', timeout: 15_000 });
    } catch {
        const offered = await page.locator('[data-lifecycle-dropdown-target="menu"]').innerText().catch(() => '');
        problems.push(`"${name}" not offered on the document page (menu: ${offered.replace(/\s+/g, ' ').trim()})`);
        return false;
    }
    const posted = page.waitForResponse((r) => r.url().includes('/transition') && r.request().method() === 'POST', { timeout: 60_000 });
    // On success the menu reloads the page itself (lifecycle_dropdown_controller.js).
    const reloaded = page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60_000 }).catch(() => null);
    try {
        await item.click({ timeout: 10_000 });
    } catch {
        // What a person would hit instead of the menu entry: a finding, then the entry is pressed directly.
        const cover = await item.evaluate((el) => {
            const r = el.getBoundingClientRect();
            const top = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
            return top === null ? 'nothing' : `${top.tagName.toLowerCase()}.${String(top.className).replace(/\s+/g, '.')}`;
        });
        problems.push(`"${name}" menu entry not clickable, covered by ${cover}`);
        await item.dispatchEvent('click');
    }
    const response = await posted;
    // The controller reloads on success, after which the body is gone: the status is the answer then.
    const answer = await response.text().catch(() => '');
    console.log(`policy: ${name} → ${response.status()} ${answer.slice(0, 200)}`);
    if (response.status() !== 200) {
        problems.push(`${name}: ${response.status()} ${answer.slice(0, 300)}`);
        return false;
    }
    await reloaded;
    return true;
}

test('policy: generate, review, approve, acknowledge', async ({ page }) => {
    test.setTimeout(600_000);
    let actions = 0;
    numbers.flowsWalked = 0;

    await login(page, 'ciso');
    await page.goto('/de/policy-wizard', { waitUntil: 'domcontentloaded' });
    const form = page.locator('form[action$="/policy-wizard/topic"]');
    if ((await form.count()) === 0) {
        problems.push('no "generate one policy" form on /de/policy-wizard for the CISO');
        return;
    }
    if ((await form.locator('select[name="topic"] option[value="access_control"]').count()) === 0) {
        problems.push('the access policy is not offered on /de/policy-wizard (no ISO policy templates?)');
        return;
    }
    await form.locator('select[name="topic"]').selectOption('access_control');
    await Promise.all([page.waitForURL(/\/de\/document\/\d+$/, { timeout: 120_000 }), form.locator('button[type="submit"]').click()]);
    actions++;
    console.log(`policy: generated ${page.url()}`);
    const id = Number(page.url().match(/\/document\/(\d+)$/)?.[1]);

    if (!(await transition(page, 'submit_for_review'))) return;
    actions++;
    if (!(await transition(page, 'approve'))) return;
    actions++;
    console.log('policy: submitted and approved');

    const api = await page.request.get(`/api/documents/${id}`, { headers: { Accept: 'application/ld+json' } });
    if (!api.ok()) {
        problems.push(`GET /api/documents/${id} answered ${api.status()}`);
        return;
    }
    const doc = await api.json();
    const body = String(doc.policyBody ?? '');
    numbers.status = String(doc.status);
    numbers.actionsToApproved = actions;
    numbers.words = body.split(/\s+/).filter((w) => /[\p{L}\p{N}]/u.test(w)).length;
    numbers.placeholders = (body.match(/\[zu ergänzen|\{\{/g) ?? []).length;
    numbers.annexRows = (body.split('## Festgelegte Werte')[1] ?? '').split('\n').filter((l) => /^\|(?!\s*-)/.test(l)).length - 1;

    if (doc.status !== 'approved') problems.push(`status after approval: ${doc.status}`);
    if (actions > LIMITS.actions) problems.push(`${actions} actions until approved (limit ${LIMITS.actions})`);
    if (body === '') problems.push('policy text not readable over REST');
    if ((numbers.placeholders as number) > 0) problems.push(`${numbers.placeholders} open placeholders`);
    if ((numbers.words as number) > LIMITS.words) problems.push(`${numbers.words} words (budget ${LIMITS.words})`);

    await login(page, 'user');
    await page.goto('/de/policy-ack/inbox', { waitUntil: 'domcontentloaded' });
    const ack = page.locator(`form[action*="/policy-ack/acknowledge/${id}"] button[type="submit"]`);
    if ((await ack.count()) === 0) {
        problems.push('approved policy not in the plain user\'s acknowledgement inbox');
        return;
    }
    // Already on the inbox, so wait for the form's own round trip rather than for the URL.
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 30_000 }), ack.first().click()]);
    numbers.userActionsToAcknowledge = 1;
    if ((await page.locator(`form[action*="/policy-ack/acknowledge/${id}"]`).count()) !== 0) {
        problems.push('acknowledgement did not close the inbox item');
    }
    numbers.flowsWalked = 1;
});
