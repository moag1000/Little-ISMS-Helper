import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import BulkActions from '../../../assets/controllers/bulk_actions_controller.js';
import { faT } from '../../../assets/js/fa-i18n.js';
import { faConfirm } from '../../../assets/js/fa-alerts.js';
import { mount, stopAll, tick } from '../support/mount.js';

const DICT = {
    'bulk_actions.review_confirm': 'Review für %count% Einträge bestätigen?',
    'bulk_actions.review_confirm_one': 'Review für diesen Eintrag bestätigen?',
};

const bar = (buttons) => `
  <div data-controller="bulk-actions" data-bulk-actions-endpoint-value="/de/risk">
    <input type="checkbox" value="1" data-bulk-actions-target="item" data-action="change->bulk-actions#selectItem">
    <div id="bar" data-bulk-actions-target="actionBar" hidden>
      <span data-bulk-actions-target="count"></span>
      ${buttons}
      <button type="button" data-action="click->bulk-actions#deselectAll">x</button>
    </div>
  </div>`;

describe('faT — singular', () => {
    beforeEach(() => { window.translations = { ui: DICT }; });
    afterEach(() => { delete window.translations; });

    it('uses <key>_one for exactly one, the plain key otherwise', () => {
        expect(faT('bulk_actions.review_confirm', { '%count%': 1 })).toBe('Review für diesen Eintrag bestätigen?');
        expect(faT('bulk_actions.review_confirm', { '%count%': 2 })).toBe('Review für 2 Einträge bestätigen?');
        expect(faT('bulk_actions.review_confirm', { '%count%': 0 })).toBe('Review für 0 Einträge bestätigen?');
    });
});

describe('bulk bar', () => {
    afterEach(() => stopAll());

    it('stays hidden when the role has no action, shows with one', async () => {
        let ctx = await mount('bulk-actions', BulkActions, bar(''));
        ctx.element.querySelector('input').click();
        await tick();
        expect(document.getElementById('bar').hidden).toBe(true);
        stopAll();

        ctx = await mount('bulk-actions', BulkActions,
            bar('<button type="button" data-action="click->bulk-actions#bulkExport">e</button>'));
        ctx.element.querySelector('input').click();
        await tick();
        expect(document.getElementById('bar').hidden).toBe(false);
    });
});

describe('faConfirm', () => {
    afterEach(() => { document.body.innerHTML = ''; });

    it('draws an Aurora icon, not an unloaded Bootstrap icon', () => {
        void faConfirm('Löschen?', { tone: 'danger' });
        const icon = document.querySelector('.fa-confirm__icon i');
        expect(icon.className).toContain('fa-icon--status-critical');
        expect(icon.className).not.toContain('bi');
    });
});
