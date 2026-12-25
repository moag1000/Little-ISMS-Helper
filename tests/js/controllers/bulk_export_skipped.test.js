import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import BulkActions from '../../../assets/controllers/bulk_actions_controller.js';
import { mount, stopAll, tick } from '../support/mount.js';

const FIXTURE = `
  <div data-controller="bulk-actions" data-bulk-actions-endpoint-value="/en/document">
    <input type="checkbox" value="7" checked data-bulk-actions-target="item">
    <div data-bulk-actions-target="actionBar" data-bulk-actions-csrf-token="tok">
      <button id="export" type="button" data-action="click->bulk-actions#bulkExport">export</button>
    </div>
  </div>`;

const toasts = [];
const flush = async () => { for (let i = 0; i < 4; i += 1) { await tick(); } };
const zip = (skipped) => ({
    ok: true,
    status: 200,
    blob: () => Promise.resolve(new Blob(['x'])),
    headers: { get: (n) => ({ 'Content-Disposition': 'attachment; filename="d.zip"', 'X-Documents-Skipped': skipped })[n] ?? null },
});

describe('bulk-actions — export with skipped documents', () => {
    beforeEach(() => {
        toasts.length = 0;
        document.addEventListener('toast:show', (e) => toasts.push(e.detail));
        window.translations = { ui: { 'bulk_actions.export_skipped': '%count% skipped: %names%' } };
        window.URL.createObjectURL = vi.fn(() => 'blob:x');
        window.URL.revokeObjectURL = vi.fn();
    });
    afterEach(() => stopAll());

    it('warns and names the documents the server skipped', async () => {
        global.fetch = vi.fn().mockResolvedValueOnce(zip('a.pdf,b.pdf'));
        const { element } = await mount('bulk-actions', BulkActions, FIXTURE);
        element.querySelector('#export').click();
        await flush();
        expect(toasts.at(-1).type).toBe('warning');
        expect(JSON.stringify(toasts.at(-1))).toContain('a.pdf, b.pdf');
    });

    it('stays a plain success when nothing was skipped', async () => {
        global.fetch = vi.fn().mockResolvedValueOnce(zip(''));
        const { element } = await mount('bulk-actions', BulkActions, FIXTURE);
        element.querySelector('#export').click();
        await flush();
        expect(toasts.at(-1).type).toBe('success');
    });
});
