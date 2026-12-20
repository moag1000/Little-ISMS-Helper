#!/usr/bin/env node
// Persona-driven screenshot capture for Little ISMS Helper.
//
// Usage:
//   SCREENSHOT_BASE_URL=http://localhost:8000 \
//   SCREENSHOT_USER=screenshots@local.test \
//   SCREENSHOT_PASS='...' \
//   node scripts/screenshots/capture.mjs [--persona=isb-practitioner] [--theme=light] [--screen=dashboard]
//
// Output: var/screenshots/<persona>/<theme>/<screen>.png
//
// --docs refreshes the pictures the documentation uses: every PNG that exists under
// docs/sichtwechsel/img/ is taken again in place (light theme, window size instead of the
// full page). A page that answers an error or redirects is reported and its picture kept.

import { chromium } from 'playwright';
import { readFileSync, mkdirSync, existsSync, readdirSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { load as yamlLoad } from 'js-yaml';

const __dirname = dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = resolve(__dirname, '..', '..');
const CONFIG_PATH = resolve(__dirname, 'personas.yaml');
const OUTPUT_ROOT = resolve(PROJECT_ROOT, 'var', 'screenshots');
const DOCS_ROOT = resolve(PROJECT_ROOT, 'docs', 'sichtwechsel', 'img');
const STORAGE_STATE = resolve(PROJECT_ROOT, 'var', 'screenshots', '.auth-state.json');

const BASE_URL = process.env.SCREENSHOT_BASE_URL || 'http://127.0.0.1:8000';
const USER = process.env.SCREENSHOT_USER || 'screenshots@local.test';
const PASS = process.env.SCREENSHOT_PASS || 'Screenshots-Aurora-2026!';
const HEADLESS = process.env.SCREENSHOT_HEADED !== '1';

const args = Object.fromEntries(
    process.argv.slice(2)
        .filter(a => a.startsWith('--'))
        .map(a => {
            const [k, v = 'true'] = a.replace(/^--/, '').split('=');
            return [k, v];
        }),
);

function loadConfig() {
    return yamlLoad(readFileSync(CONFIG_PATH, 'utf8'));
}

function ensureDir(path) {
    if (!existsSync(path)) mkdirSync(path, { recursive: true });
}

async function login(context) {
    const page = await context.newPage();
    const loginUrl = new URL('/de/login', BASE_URL).toString();
    await page.goto(loginUrl, { waitUntil: 'domcontentloaded' });
    await page.fill('input[name="_username"]', USER);
    await page.fill('input[name="_password"]', PASS);
    // Wait for the POST response so we can check the actual auth result
    // (Turbo/CSRF JS sometimes leaves the URL bar on /login even though the
    //  server returned a 302 to /dashboard).
    const [postResponse] = await Promise.all([
        page.waitForResponse(r => r.request().method() === 'POST' && r.url().includes('/login')),
        page.click('button[type="submit"]'),
    ]);
    const postStatus = postResponse.status();
    const redirectTo = postResponse.headers().location || '';
    if (postStatus !== 302 || redirectTo.includes('/login')) {
        const errEl = await page.locator('.fa-alert--danger, .alert-danger, .invalid-feedback').first().textContent().catch(() => null);
        throw new Error(`Login failed (POST ${postStatus} → ${redirectTo || 'n/a'}). Error text: ${errEl ?? 'n/a'}. Check SCREENSHOT_USER/SCREENSHOT_PASS and run: php bin/console app:create-screenshot-user`);
    }
    // Wait for browser to follow the 302 (Turbo or normal nav) before doing anything else.
    await page.waitForURL(u => !u.toString().includes('/login'), { timeout: 10_000 }).catch(() => {});
    if (page.url().includes('/login') || page.url().includes('/mfa')) {
        throw new Error(`Post-login navigation failed: still on ${page.url()}. MFA may be required for this user.`);
    }
    await context.storageState({ path: STORAGE_STATE });
    await page.close();
    console.log(`  → logged in as ${USER}, session stored at ${STORAGE_STATE}`);
}

async function captureOne(browser, persona, theme, screen, viewport, docsFile = null) {
    const context = await browser.newContext({
        viewport,
        storageState: STORAGE_STATE,
        locale: 'de-DE',
    });
    await context.addInitScript((t) => {
        try { localStorage.setItem('fa-theme', t); } catch (e) { /* no-op */ }
    }, theme);

    const page = await context.newPage();
    const url = new URL(screen.path, BASE_URL).toString();
    const outFile = docsFile ?? resolve(OUTPUT_ROOT, persona, theme, `${screen.name}.png`);
    ensureDir(dirname(outFile));

    let status = '?';
    try {
        const resp = await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 45_000 });
        status = resp ? resp.status() : 'no-response';
        const landed = new URL(page.url()).pathname.replace(/\/$/, '');
        if (docsFile && (status !== 200 || landed !== new URL(url).pathname.replace(/\/$/, ''))) {
            throw new Error(`picture kept: ${url} answered ${status} at ${landed}`);
        }
        await page.waitForSelector(screen.wait || 'body', { timeout: 10_000 }).catch(() => {});
        // give async charts/turbo a moment
        await page.waitForTimeout(800);
        // Hide Symfony Web Debug Toolbar + any dev-overlay before screenshot.
        await page.addStyleTag({
            content: `
                .sf-toolbar, .sf-minitoolbar,
                [id^="sfwdt"], [id^="sfMiniToolbar"], [id^="sfToolbarMainContent"],
                #sfwdt, #sfMiniToolbar, #sfToolbarMainContent,
                .sf-display-none { display: none !important; }
            `,
        }).catch(() => {});
        // Redact local-environment leaks before screenshot:
        //   - DB-username / -host fields in the deployment wizard show whatever
        //     was parsed from .env.local (typical: developer's mac username).
        //   - Sweep all rendered text nodes for filesystem paths, real e-mail
        //     domains, and the developer's OS user name so monitoring pages
        //     do not leak `/Users/<name>/…` into public docs.
        //   - Server-side a `path_relative` Twig filter performs the same
        //     sanitisation; this is belt-and-suspenders for content rendered
        //     before the filter is wired into a given template.
        await page.evaluate(() => {
            const REDACT = [
                ['input[name*="[user]"], input[name="setup_db_user"], input[name="DATABASE_USER"]', 'isms_user'],
                ['input[name*="[host]"], input[name="setup_db_host"], input[name="DATABASE_HOST"]', '127.0.0.1'],
                ['input[name*="[password]"], input[name="setup_db_password"]', ''],
                ['input[name*="[database]"], input[name="setup_db_name"]', 'little_isms_helper'],
            ];
            for (const [sel, val] of REDACT) {
                document.querySelectorAll(sel).forEach((el) => {
                    if (!el || el.type === 'hidden') return;
                    el.value = val;
                    el.setAttribute('value', val);
                });
            }

            // PII / environment sweep across all text nodes.
            // Patterns we strip:
            //   1. Absolute home paths: /Users/<x>/..., /home/<x>/..., /Volumes/<x>/...
            //   2. Real-domain e-mail addresses (allowlist example.com/.test/.local/.localhost)
            //   3. Local OS-username literal (`michaelbanda`, `banda`, etc.) outside paths
            const PATH_RE = /\/(?:Users|home|Volumes)\/[^/\s<>"']+\/[^\s<>"']*/g;
            const EMAIL_RE = /\b[A-Za-z0-9._%+-]+@(?!example\.com\b|local\.test\b|localhost\b|.*\.local\b|.*\.test\b)[A-Za-z0-9.-]+\.[A-Za-z]{2,}\b/g;
            const USERNAME_LITERALS = [
                /\bmichaelbanda\b/g,
                /\bbanda\b/g,
            ];

            const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
            const nodes = [];
            let n;
            while ((n = walker.nextNode())) nodes.push(n);
            for (const node of nodes) {
                let text = node.nodeValue;
                if (!text || text.length < 4) continue;
                let dirty = false;
                if (PATH_RE.test(text)) {
                    text = text.replace(PATH_RE, (m) => {
                        // Keep the suffix after the project name so var/cache/dev
                        // remains visible — useful information, not PII.
                        const tail = m.replace(/^\/(?:Users|home|Volumes)\/[^/]+\/(?:[^/]+\/)*/, '');
                        return tail ? `~/${tail}` : '~/';
                    });
                    dirty = true;
                }
                if (EMAIL_RE.test(text)) {
                    text = text.replace(EMAIL_RE, 'redacted@example.com');
                    dirty = true;
                }
                for (const ure of USERNAME_LITERALS) {
                    if (ure.test(text)) {
                        text = text.replace(ure, 'user');
                        dirty = true;
                    }
                }
                if (dirty) node.nodeValue = text;
            }
        }).catch(() => {});
        // Forms focus their first field, which scrolls the header out of view.
        if (docsFile) await page.evaluate(() => { document.activeElement?.blur(); window.scrollTo({ top: 0, behavior: 'instant' }); });
        await page.screenshot({
            path: outFile,
            fullPage: !docsFile && screen.full_page !== false,
        });
        console.log(`  ✓ [${theme}] ${persona}/${screen.name} (${status}) → ${url}`);
    } catch (err) {
        failures += 1;
        console.log(`  ✗ [${theme}] ${persona}/${screen.name} → ${err.message}`);
    } finally {
        await context.close();
    }
}

let failures = 0;

/** One task per picture in docs/sichtwechsel/img, matched to the catalogue by screen name. */
function docsTasks(config) {
    const byName = new Map();
    for (const [personaKey, persona] of Object.entries(config.personas)) {
        for (const screen of persona.screens) {
            byName.set(`${personaKey}/${screen.name}`, screen);
            if (!byName.has(screen.name)) byName.set(screen.name, screen);
        }
    }
    return readdirSync(DOCS_ROOT, { recursive: true })
        .filter((file) => file.endsWith('.png'))
        .map((file) => file.slice(0, -4))
        .filter((key) => !args.screen || key.endsWith(`/${args.screen}`))
        .flatMap((key) => {
            const screen = byName.get(key) ?? byName.get(key.split('/').pop());
            if (screen) return [{ key, screen }];
            failures += 1;
            console.log(`  ✗ ${key}: not in personas.yaml, picture kept`);
            return [];
        });
}

function filterPersonas(config) {
    const wantedPersona = args.persona;
    const wantedTheme = args.theme;
    const wantedScreen = args.screen;

    const personas = Object.entries(config.personas)
        .filter(([k]) => !wantedPersona || k === wantedPersona);
    const themes = config.config.themes.filter(t => !wantedTheme || t === wantedTheme);

    return personas.flatMap(([personaKey, personaDef]) =>
        themes.flatMap(theme =>
            personaDef.screens
                .filter(s => !wantedScreen || s.name === wantedScreen)
                .map(screen => ({ personaKey, personaDef, theme, screen })),
        ),
    );
}

async function main() {
    const config = loadConfig();
    const viewport = config.config.viewport;
    const docs = args.docs ? docsTasks(config) : [];
    const tasks = args.docs ? docs : filterPersonas(config);
    if (tasks.length === 0) {
        console.error('No matching screens. Check --persona / --theme / --screen filters.');
        process.exit(1);
    }

    console.log(`Capturing ${tasks.length} screens (base: ${BASE_URL}, user: ${USER}).`);
    ensureDir(dirname(STORAGE_STATE));

    const browser = await chromium.launch({ headless: HEADLESS });
    const authContext = await browser.newContext({ viewport, locale: 'de-DE' });
    try {
        await login(authContext);
    } finally {
        await authContext.close();
    }

    if (args.docs) {
        const queue = [...docs];
        await Promise.all(Array.from({ length: 4 }, async () => {
            for (let t = queue.shift(); t; t = queue.shift()) {
                await captureOne(browser, t.key.split('/')[0], 'light', t.screen, { ...viewport, height: 1100 }, resolve(DOCS_ROOT, `${t.key}.png`));
            }
        }));
        await browser.close();
        console.log(`\nDone. ${docs.length} pictures, ${failures} problem(s).`);
        process.exit(failures > 0 ? 1 : 0);
    }

    const grouped = tasks.reduce((acc, t) => {
        (acc[t.personaKey] ??= []).push(t);
        return acc;
    }, {});

    for (const [personaKey, personaTasks] of Object.entries(grouped)) {
        console.log(`\n— ${personaKey} (${personaTasks[0].personaDef.label})`);
        for (const t of personaTasks) {
            await captureOne(browser, t.personaKey, t.theme, t.screen, viewport);
        }
    }

    await browser.close();
    console.log(`\nDone. Output: ${OUTPUT_ROOT}`);
}

main().catch(err => {
    console.error(err);
    process.exit(1);
});
