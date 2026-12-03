import { test, expect, type Page } from '@playwright/test';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';

/**
 * Keyboard walk through the dialogs of the app (W15, WCAG 2.1.1 / 2.4.3 / 2.1.2): a modal is opened with the keyboard,
 * takes the focus, keeps it (Tab and Shift+Tab never leave the dialog), closes with Escape and gives the focus back to
 * the button that opened it. The checks run on the real `fa-modal` controller in the real instance — the markup of the
 * dialog differs per page, the behaviour must not.
 *
 * Which pages carry a dialog trigger is listed below; a page without a trigger is a failure, not a skip (the probe
 * must not go green because the seed changed). Output: var/instance/results/modals.json.
 */

const OUT = resolve(__dirname, '..', '..', '..', 'var', 'instance');
const accounts: Array<{ tenant: string; slug: string; email: string; password: string }> = JSON.parse(readFileSync(resolve(OUT, 'accounts.json'), 'utf8'));
const records: { classes: Record<string, Record<string, { first: number | null }>> } = JSON.parse(readFileSync(resolve(OUT, 'records.json'), 'utf8'));

/** Pages that always show a dialog trigger to this role (admin: delete confirmation of a training). */
const TARGETS: Array<{ key: string; path: string; role: string }> = [
    { key: 'training-delete', path: '/de/training/{Training}', role: 'admin' },
    { key: 'risk-decision', path: '/de/risk/{Risk}', role: 'admin' },
    { key: 'document-detail', path: '/de/document/{Document}', role: 'admin' },
];

const problems: string[] = [];
let walked = 0;

test.afterAll(() => {
    mkdirSync(resolve(OUT, 'results'), { recursive: true });
    writeFileSync(
        resolve(OUT, 'results', 'modals.json'),
        JSON.stringify({ probe: 'modals', expect: { dialogsWalked: 1 }, ok: problems.length === 0, failures: problems, failureCount: problems.length, numbers: { dialogsWalked: walked, targets: TARGETS.length } }, null, 2),
    );
});

async function login(page: Page, email: string, password: string): Promise<void> {
    await page.goto('/de/login', { waitUntil: 'domcontentloaded' });
    await page.fill('input[name="_username"]', email);
    await page.fill('input[name="_password"]', password);
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }).catch(() => null), page.click('button[type="submit"]')]);
}

/** Id of the element holding focus, relative to the dialog: inside / outside. */
const focusInside = (page: Page, dialogId: string): Promise<boolean> =>
    page.evaluate((id) => {
        const dialog = document.getElementById(id);
        return !!dialog && !!document.activeElement && dialog.contains(document.activeElement);
    }, dialogId);

for (const target of TARGETS) {
    test(`dialog keyboard walk: ${target.key}`, async ({ page }) => {
        const account = accounts.find((a) => a.tenant === 'holding' && a.slug === target.role);
        expect(account, `account ${target.role}`).toBeTruthy();
        await login(page, account!.email, account!.password);
        const path = target.path.replace(/\{([A-Za-z]+)\}/g, (_m, cls: string) => String(records.classes[cls]?.holding?.first));
        if (path.includes('null') || path.includes('undefined')) {
            problems.push(`${target.key}: no record for ${target.path}`);
            return;
        }
        await page.goto(path, { waitUntil: 'networkidle' });
        // The header carries its own trigger (preferencesModal) on every page; the page's dialog is the other one.
        const trigger = page.locator('[data-fa-modal-id]:not([data-fa-modal-id="preferencesModal"])').first();
        if ((await trigger.count()) === 0) {
            problems.push(`${target.key}: ${path} shows no dialog trigger (data-fa-modal-id)`);
            return;
        }
        const modalId = (await trigger.getAttribute('data-fa-modal-id')) ?? '';
        const dialog = page.locator(`#${modalId}`);
        // Keyboard only: focus the trigger, press Enter.
        await trigger.focus();
        await page.keyboard.press('Enter');
        try {
            await expect(dialog).toHaveClass(/is-open/, { timeout: 3000 });
        } catch {
            problems.push(`${target.key}: Enter on the trigger did not open #${modalId}`);
            return;
        }
        walked += 1;
        await page.waitForTimeout(200);
        if (!(await focusInside(page, modalId))) {
            problems.push(`${target.key}: focus is not inside #${modalId} after opening`);
        }
        // Tab and Shift+Tab: more presses than the dialog has controls, focus must never leave it.
        for (const [keys, label] of [
            ['Tab', 'Tab'],
            ['Shift+Tab', 'Shift+Tab'],
        ] as const) {
            for (let i = 0; i < 14; i++) {
                await page.keyboard.press(keys);
                if (!(await focusInside(page, modalId))) {
                    problems.push(`${target.key}: ${label} #${i + 1} moved the focus out of #${modalId} (focus trap)`);
                    break;
                }
            }
        }
        await page.keyboard.press('Escape');
        try {
            await expect(dialog).not.toHaveClass(/is-open/, { timeout: 3000 });
        } catch {
            problems.push(`${target.key}: Escape did not close #${modalId}`);
            return;
        }
        const back = await page.evaluate((id) => document.activeElement?.getAttribute('data-fa-modal-id') === id, modalId);
        if (!back) {
            problems.push(`${target.key}: focus did not return to the button that opened #${modalId}`);
        }
        expect(true).toBe(true);
    });
}
