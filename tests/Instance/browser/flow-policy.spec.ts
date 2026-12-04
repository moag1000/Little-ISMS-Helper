import { test, expect, type Page } from '@playwright/test';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';

/**
 * The path of one policy through the real instance, as a CISO and a member of the audience walk it: generate the
 * access policy with one action from what the organisation recorded, send it to review, approve it, then the
 * acknowledgement by a plain user. Measures what the pilot of the policy rework promised (thread N0–N6): at most
 * three actions until approved, no open placeholder, not longer than the old text (814 words, DE, ISO only), the
 * text readable over REST, the acknowledgement closes the user's inbox item. Output: var/instance/results/policy.json.
 */

const OUT = resolve(__dirname, '..', '..', '..', 'var', 'instance');
const accounts: Array<{ tenant: string; slug: string; email: string; password: string }> = JSON.parse(readFileSync(resolve(OUT, 'accounts.json'), 'utf8'));

const LIMITS = { actions: 3, words: 814 };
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

/** One lifecycle step from the dropdown on the document page; the controller reloads the page on success. */
async function transition(page: Page, name: string): Promise<void> {
    await page.click('[data-lifecycle-dropdown-target="trigger"]');
    const item = page.locator(`[data-lifecycle-dropdown-target="menu"] button[data-transition="${name}"]`);
    await item.waitFor({ state: 'visible', timeout: 15_000 });
    await Promise.all([page.waitForEvent('load', { timeout: 30_000 }), item.click()]);
}

test('policy: generate, review, approve, acknowledge', async ({ page }) => {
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

    await transition(page, 'submit_for_review');
    actions++;
    await transition(page, 'approve');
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
    if ((numbers.words as number) > LIMITS.words) problems.push(`${numbers.words} words (old text ${LIMITS.words})`);

    await login(page, 'user');
    await page.goto('/de/policy-ack/inbox', { waitUntil: 'domcontentloaded' });
    const ack = page.locator(`form[action*="/policy-ack/acknowledge/${id}"] button[type="submit"]`);
    if ((await ack.count()) === 0) {
        problems.push('approved policy not in the plain user\'s acknowledgement inbox');
        return;
    }
    await Promise.all([page.waitForURL(/\/policy-ack\/inbox/, { timeout: 30_000 }), ack.first().click()]);
    numbers.userActionsToAcknowledge = 1;
    if ((await page.locator(`form[action*="/policy-ack/acknowledge/${id}"]`).count()) !== 0) {
        problems.push('acknowledgement did not close the inbox item');
    }
    numbers.flowsWalked = 1;
});
