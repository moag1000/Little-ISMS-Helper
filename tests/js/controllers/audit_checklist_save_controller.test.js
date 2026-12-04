import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import Controller from '../../../assets/controllers/audit_checklist_save_controller.js';
import { mount, tick, stopAll } from '../support/mount.js';

const FIXTURE = `
  <div data-controller="audit-checklist-save" data-audit-checklist-save-url-value="/save" data-audit-checklist-save-csrf-token-value="t">
    <span data-audit-checklist-save-target="status"></span>
    <select class="status-select" data-item-id="1"><option value="open">open</option><option value="ok">ok</option></select>
    <button type="button" data-audit-checklist-save-target="button" data-action="click->audit-checklist-save#save">Save</button>
  </div>`;

describe('audit checklist save state line', () => {
    beforeEach(() => {
        window.faToast = vi.fn();
        globalThis.fetch = vi.fn().mockResolvedValue({ ok: true, json: async () => ({ message: 'ok' }) });
    });
    afterEach(() => stopAll());

    const status = (el) => el.querySelector('[data-audit-checklist-save-target="status"]').dataset.state;

    it('shows unsaved after an edit, saved after a successful save', async () => {
        const { element } = await mount('audit-checklist-save', Controller, FIXTURE);
        element.querySelector('select').dispatchEvent(new Event('change', { bubbles: true }));
        expect(status(element)).toBe('unsaved');

        element.querySelector('button').click();
        await tick();
        await tick();
        expect(status(element)).toBe('saved');
    });

    it('shows failed, never a silent success, when the save is refused', async () => {
        globalThis.fetch = vi.fn().mockResolvedValue({ ok: false, json: async () => ({ error: 'no' }) });
        const { element } = await mount('audit-checklist-save', Controller, FIXTURE);
        element.querySelector('button').click();
        await tick();
        await tick();
        expect(status(element)).toBe('failed');
    });
});
