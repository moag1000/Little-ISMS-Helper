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
// --docs takes the pictures of the documentation instead: the walkthroughs of walkthroughs.yaml, each
// signed in as its own person of the demo organisation (scripts/screenshots/demo), written to
// docs/sichtwechsel/img/<persona>/<step>.png (light theme, window size instead of the full page).
//
// A page that answers an error or redirects is reported and no picture is taken (exit code 1).
// Pages of the setup wizard (open_setup in personas.yaml) are taken by capture-setup.mjs.

import { chromium } from 'playwright';
import { readFileSync, mkdirSync, existsSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { userInfo } from 'node:os';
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
// Days the browser clock is moved; only together with a server and database on the same moved clock (docs/sichtwechsel/README.md).
const CLOCK_DAYS = Number(process.env.SCREENSHOT_CLOCK_DAYS || 0);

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

async function login(context, user, storageState) {
    const page = await context.newPage();
    const loginUrl = new URL('/de/login', BASE_URL).toString();
    await page.goto(loginUrl, { waitUntil: 'domcontentloaded' });
    await page.fill('input[name="_username"]', user);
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
    await context.storageState({ path: storageState });
    await page.close();
    console.log(`  → logged in as ${user}`);
}

async function captureOne(browser, persona, theme, screen, viewport, docsFile = null, storageState = STORAGE_STATE) {
    const context = await browser.newContext({
        viewport,
        storageState,
        locale: 'de-DE',
    });
    await context.addInitScript((t) => {
        try { localStorage.setItem('fa-theme', t); } catch (e) { /* no-op */ }
    }, theme);
    if (CLOCK_DAYS) {
        await context.addInitScript((offset) => {
            const RealDate = Date;
            window.Date = class extends RealDate {
                constructor(...parts) { if (parts.length) super(...parts); else super(RealDate.now() + offset); }
                static now() { return RealDate.now() + offset; }
            };
        }, CLOCK_DAYS * 86_400_000);
    }

    const page = await context.newPage();
    const url = new URL(screen.path, BASE_URL).toString();
    const outFile = docsFile ?? resolve(OUTPUT_ROOT, persona, theme, `${screen.name}.png`);
    ensureDir(dirname(outFile));

    let status = '?';
    try {
        const resp = await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 45_000 });
        status = resp ? resp.status() : 'no-response';
        const landed = new URL(page.url()).pathname.replace(/\/$/, '');
        if (status !== 200 || (!screen.redirects && landed !== new URL(url).pathname.replace(/\/$/, ''))) {
            throw new Error(`no picture taken: ${url} answered ${status} at ${landed}`);
        }
        await page.waitForSelector(screen.wait || 'body', { timeout: 10_000 }).catch(() => {});
        // give async charts/turbo a moment
        await page.waitForTimeout(800);
        if (docsFile) await followStep(page, screen);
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
        await page.evaluate((osUser) => {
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
            //   3. Local OS-username literal (the OS user running this script) outside paths
            const PATH_RE = /\/(?:Users|home|Volumes)\/[^/\s<>"']+\/[^\s<>"']*/g;
            const EMAIL_RE = /\b[A-Za-z0-9._%+-]+@(?!example\.com\b|local\.test\b|localhost\b|.*\.local\b|.*\.test\b)[A-Za-z0-9.-]+\.[A-Za-z]{2,}\b/g;
            const USERNAME_LITERALS = osUser
                ? [new RegExp(`\\b${osUser.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\b`, 'g')]
                : [];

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
        }, userInfo().username).catch(() => {});
        // Forms focus their first field, which scrolls the header out of view.
        if (docsFile && !screen.click) await scrollToStep(page, screen);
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

/** One task per step of the walkthroughs, taken as the person the walkthrough belongs to. */
function docsTasks() {
    const walkthroughs = yamlLoad(readFileSync(resolve(__dirname, 'walkthroughs.yaml'), 'utf8'));
    return Object.entries(walkthroughs)
        .filter(([persona]) => !args.persona || persona === args.persona)
        .flatMap(([persona, { user, steps }]) => steps
            .filter((step) => !args.screen || step.name === args.screen)
            .map((screen) => ({ persona, user: screen.user ?? user, screen })));
}

/** Follows a step to its record and place on the page; anything missing is an error, never a wrong picture. */
async function followStep(page, step) {
    for (const text of [step.open ?? []].flat()) {
        const href = await page.locator('main a[href]').evaluateAll((all, { pattern, last }) => {
            const links = last ? all.reverse() : all;
            const wanted = new RegExp(pattern);
            const text = (node) => (node?.textContent ?? '').replace(/\s+/g, ' ').trim();
            const record = (a) => /\/\d+$/.test(a.pathname);
            return (links.find((a) => wanted.test(text(a)) && !a.getAttribute('href').startsWith('#'))
                ?? links.find((a) => record(a) && wanted.test(text(a.closest('tr, .fa-entity-card, .card')))))?.href;
        }, { pattern: text, last: step.last === true });
        if (!href) throw new Error(`no link "${text}" on ${page.url()}`);
        const response = await page.goto(href, { waitUntil: 'domcontentloaded', timeout: 45_000 });
        if (response?.status() !== 200) throw new Error(`${href} answered ${response?.status()}`);
        await page.waitForTimeout(800);
    }
    if (step.click) {
        await page.locator(`main ${step.click}`).first().click({ timeout: 5_000 });
        await page.waitForTimeout(600);
    }
}

async function scrollToStep(page, step) {
    const found = await page.evaluate((show) => {
        document.activeElement?.blur();
        if (!show) {
            window.scrollTo({ top: 0, behavior: 'instant' });
            return true;
        }
        let target = null;
        try { target = document.querySelector(`main ${show}`); } catch { /* a heading text, not a selector */ }
        target ??= [...document.querySelectorAll('main h2, main h3, main h4')].find((h) => h.offsetParent && h.textContent.includes(show));
        if (!target) return false;
        window.scrollTo({ top: target.getBoundingClientRect().top + window.scrollY - 140, behavior: 'instant' });
        return true;
    }, step.show ?? null);
    if (!found) throw new Error(`nothing to show for "${step.show}" on ${page.url()}`);
    await page.waitForTimeout(200);
    // A frame that loads when it comes into view (status history) shows its content, not "loading".
    await page.waitForFunction(() => !document.querySelector('turbo-frame[busy]'), null, { timeout: 5_000 }).catch(() => {});
    // The counters in the menu arrive by their own request.
    await page.waitForLoadState('networkidle', { timeout: 10_000 }).catch(() => {});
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
                .filter(s => !s.open_setup && (!wantedScreen || s.name === wantedScreen))
                .map(screen => ({ personaKey, personaDef, theme, screen })),
        ),
    );
}

async function inParallel(tasks, capture) {
    const queue = [...tasks];
    await Promise.all(Array.from({ length: 4 }, async () => {
        for (let t = queue.shift(); t; t = queue.shift()) await capture(t);
    }));
}

async function main() {
    const config = loadConfig();
    const viewport = config.config.viewport;
    const docs = args.docs ? docsTasks() : [];
    const tasks = args.docs ? docs : filterPersonas(config);
    if (tasks.length === 0) {
        console.error('No matching screens. Check --persona / --theme / --screen filters.');
        process.exit(1);
    }

    console.log(`Capturing ${tasks.length} screens (base: ${BASE_URL}).`);
    ensureDir(dirname(STORAGE_STATE));

    const browser = await chromium.launch({ headless: HEADLESS });
    const stateOf = (user) => (user === USER ? STORAGE_STATE : resolve(dirname(STORAGE_STATE), `.auth-${user}.json`));
    for (const user of new Set(tasks.map((t) => t.user ?? USER))) {
        const authContext = await browser.newContext({ viewport, locale: 'de-DE' });
        try {
            await login(authContext, user, stateOf(user));
        } finally {
            await authContext.close();
        }
    }

    if (args.docs) {
        await inParallel(docs, (t) => captureOne(
            browser, t.persona, 'light', t.screen, { ...viewport, height: 1100 },
            resolve(DOCS_ROOT, t.persona, `${t.screen.name}.png`), stateOf(t.user),
        ));
        await browser.close();
        console.log(`\nDone. ${docs.length} pictures, ${failures} problem(s).`);
        process.exit(failures > 0 ? 1 : 0);
    }

    await inParallel(tasks, (t) => captureOne(browser, t.personaKey, t.theme, t.screen, viewport));

    await browser.close();
    console.log(`\nDone. ${tasks.length} pictures, ${failures} problem(s). Output: ${OUTPUT_ROOT}`);
    process.exit(failures > 0 ? 1 : 0);
}

main().catch(err => {
    console.error(err);
    process.exit(1);
});
