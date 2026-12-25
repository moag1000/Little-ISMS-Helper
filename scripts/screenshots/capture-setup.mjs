#!/usr/bin/env node
// Walks through the setup wizard and takes the pictures in docs/sichtwechsel/img/setup/.
//
// Needs an instance without finished setup (no setup_complete.lock) and an EMPTY database made for this
// purpose: the wizard creates the schema, an administrator and the organisation "Musterwerk GmbH".
//
// Usage:
//   SCREENSHOT_BASE_URL=http://127.0.0.1:8000 \
//   SETUP_DB_NAME=shots_setup SETUP_DB_USER=root SETUP_DB_PASS='...' [SETUP_DB_HOST=127.0.0.1 SETUP_DB_PORT=3306] \
//   node scripts/screenshots/capture-setup.mjs

import { chromium } from 'playwright';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const BASE_URL = process.env.SCREENSHOT_BASE_URL || 'http://127.0.0.1:8000';
const OUTPUT = resolve(dirname(fileURLToPath(import.meta.url)), '../../docs/sichtwechsel/img/setup');
const { SETUP_DB_HOST = '127.0.0.1', SETUP_DB_PORT = '3306', SETUP_DB_NAME, SETUP_DB_USER, SETUP_DB_PASS = '' } = process.env;
if (!SETUP_DB_NAME || !SETUP_DB_USER) {
    console.error('SETUP_DB_NAME and SETUP_DB_USER are required (an empty database made for the pictures).');
    process.exit(1);
}

const browser = await chromium.launch();
const page = await (await browser.newContext({ viewport: { width: 1440, height: 1100 }, locale: 'de-DE' })).newPage();
page.setDefaultTimeout(15_000);
const here = () => new URL(page.url()).pathname;
const missing = new Set(['step0-welcome', 'step1-requirements', 'step2-database-config', 'industry-preset',
    'step7-modules', 'step8-compliance-frameworks', 'step10-sample-data', 'step11-complete']);

async function shot(step, file = `setup-${step}`) {
    await page.waitForTimeout(700);
    await page.addStyleTag({ content: '.sf-toolbar,[id^=sfwdt]{display:none!important}' });
    await page.evaluate(() => { document.activeElement?.blur(); window.scrollTo({ top: 0, behavior: 'instant' }); });
    await page.screenshot({ path: `${OUTPUT}/${file}.png` });
    missing.delete(step);
    console.log(`  ✓ ${file}`);
}

/** Clicks and waits until the wizard is on another step. */
async function go(target) {
    const from = here();
    const element = typeof target === 'string' ? page.locator(target).first() : target;
    await Promise.all([
        page.waitForURL((url) => url.pathname !== from, { timeout: 90_000 }).catch(() => {}),
        element.click(),
    ]);
}

async function fillDatabase(user, password) {
    const values = { host: SETUP_DB_HOST, port: SETUP_DB_PORT, name: SETUP_DB_NAME, user, password };
    for (const [name, value] of Object.entries(values)) {
        await page.locator(`[name$="[${name}]"]:visible`).first().fill(value);
    }
}

const steps = {
    'step0-welcome': async () => {
        await shot('step0-welcome');
        await shot('step0-welcome', 'setup-wizard');
        await go('a[href*="step1"]');
    },
    'step1-requirements': async () => { await shot('step1-requirements'); await go('a[href*="step2"]'); },
    'step2-database-config': async () => {
        await fillDatabase('isms_user', 'x'); // the picture shows neutral values, not the real account
        await shot('step2-database-config');
        await fillDatabase(SETUP_DB_USER, SETUP_DB_PASS);
        await go('form button[type=submit]');
    },
    'step3-restore-backup': async () => {
        const schema = page.locator('button:has-text("Schema"), button:has-text("Datenbank")').first();
        if (await schema.count()) { await schema.click(); await page.waitForTimeout(45_000); }
        await go('form[action*="skip"] button');
    },
    'step4-admin-user': async () => {
        for (const input of await page.locator('form input:visible').all()) {
            const name = await input.getAttribute('name') ?? '';
            if (/email/i.test(name)) await input.fill('admin@example.com');
            else if (await input.getAttribute('type') === 'password') await input.fill('Screenshots-Aurora-2026!');
            else if (/first/i.test(name)) await input.fill('Alex');
            else if (/last/i.test(name)) await input.fill('Beispiel');
        }
        await go('form button[type=submit]');
    },
    'step5-email-config': () => go('form[action*="skip"] button'),
    'step6-organisation-info': async () => {
        await page.locator('[name="organisation_info[name]"]').fill('Musterwerk GmbH');
        await page.locator('[name="organisation_info[industries][]"]').selectOption({ index: 5 }, { force: true });
        await page.locator('[name="organisation_info[employee_count]"]').selectOption({ index: 3 });
        await go('form button[type=submit]');
    },
    'industry-preset': async () => { await shot('industry-preset'); await go(page.locator('form[action*="preset"] button[type=submit]').last()); },
    'step7-modules': async () => { await shot('step7-modules'); await go('form button[type=submit]'); },
    'step8-compliance-frameworks': async () => { await shot('step8-compliance-frameworks'); await go('form button[type=submit]'); },
    'step9-base-data': async () => {
        // A preset jumps over the modules and frameworks; go back once to show them.
        if (missing.has('step7-modules')) await page.goto(`${BASE_URL}/de/setup/step7-modules`);
        else await submitOrContinue();
    },
    'step10-sample-data': async () => { await shot('step10-sample-data'); await submitOrContinue(); },
};

/** Import steps either move on by themselves or stay and offer a link to the next step. */
async function submitOrContinue() {
    const from = here();
    await go(page.locator('form button[type=submit]:visible').first());
    if (here() === from) await go('a[href*="step10"], a[href*="step11"]');
}

await page.goto(`${BASE_URL}/de/setup`);
for (let previous = '', i = 0; i < 25; i += 1) {
    await page.waitForLoadState('load').catch(() => {});
    await page.waitForTimeout(600);
    const step = here().split('/').pop();
    if (step === 'step11-complete') { await shot(step); break; }
    if (step === previous) { console.error(`  ✗ stuck at ${here()}`); break; }
    previous = step;
    await (steps[step] ?? (() => go('form button[type=submit]')))();
}
await browser.close();

console.log(missing.size === 0 ? '\nDone.' : `\nNot taken: ${[...missing].join(', ')}`);
process.exit(missing.size === 0 ? 0 : 1);
