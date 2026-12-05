import { describe, it, expect } from 'vitest';
import fs from 'node:fs';
import path from 'node:path';

/**
 * A literal `fa-*` class in a template that no stylesheet defines never fails anywhere, it just renders
 * wrong (`fa-cyber-btn--info`: a button without its tone; `fa-cyber-btn-block`: a link without any button
 * styling). Discovery: every literal class token of every `class="…"` attribute under templates/ against
 * every `.fa-…` selector in assets/styles/ (comments stripped). Classes built from Twig expressions
 * (`fa-x--{{ v }}`) are skipped; their values are checked by the component that builds them.
 *
 * Pure structure hooks (BEM elements without style, JS selectors) are listed with a reason in
 * fa_classes_without_rule.txt. The list may only shrink: a class that is styled now or unused is stale and
 * fails, and MAX_HOOKS may only go down. New class → write its rule or use an existing variant.
 */
const ROOT = path.resolve(__dirname, '../../..');
const MAX_HOOKS = 57;

function walk(dir, ext, out = []) {
    for (const e of fs.readdirSync(dir, { withFileTypes: true })) {
        const p = path.join(dir, e.name);
        if (e.isDirectory()) walk(p, ext, out);
        else if (p.endsWith(ext)) out.push(p);
    }
    return out;
}

const css = walk(path.join(ROOT, 'assets/styles'), '.css')
    .map((f) => fs.readFileSync(f, 'utf8').replace(/\/\*[\s\S]*?\*\//g, ''))
    .join('\n');
const defined = new Set([...css.matchAll(/\.(fa-[a-z0-9_-]+)/g)].map((m) => m[1]));

const used = new Map();
for (const file of walk(path.join(ROOT, 'templates'), '.twig')) {
    const text = fs.readFileSync(file, 'utf8');
    for (const m of text.matchAll(/class="([^"]*)"/g)) {
        const value = m[1].replace(/\{\{[\s\S]*?\}\}|\{%[\s\S]*?%\}/g, '\u0000');
        for (const token of value.split(/\s+/)) {
            if (!/^fa-[a-z0-9]+(?:[_-]+[a-z0-9]+)*$/.test(token) || token.startsWith('fa-icon--')) continue;
            if (!used.has(token)) used.set(token, new Set());
            used.get(token).add(path.relative(ROOT, file));
        }
    }
}

const hooks = new Map();
for (const raw of fs.readFileSync(path.join(__dirname, 'fa_classes_without_rule.txt'), 'utf8').split('\n')) {
    const line = raw.trim();
    if (!line || line.startsWith('#')) continue;
    const [name, ...reason] = line.split(/\s+#\s+/);
    hooks.set(name.trim(), reason.join(' # ').trim());
}

describe('template classes have a CSS rule', () => {
    it('has no used fa-* class without a rule outside the hook list', () => {
        const missing = [...used.keys()].filter((c) => !defined.has(c) && !hooks.has(c)).sort();
        expect(missing, 'Add a rule, or use an existing variant; do not extend the hook list').toEqual([]);
    });

    it('keeps the hook list stale-free and every entry reasoned', () => {
        const stale = [...hooks.keys()].filter((c) => defined.has(c) || !used.has(c)).sort();
        expect(stale, 'Styled or unused now: delete the line').toEqual([]);
        const unreasoned = [...hooks].filter(([, r]) => r === '').map(([c]) => c);
        expect(unreasoned).toEqual([]);
    });

    it('never grows the hook list', () => {
        expect(hooks.size).toBeLessThanOrEqual(MAX_HOOKS);
    });
});
