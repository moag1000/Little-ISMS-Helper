import { describe, it, expect, beforeEach, afterEach } from 'vitest';
import Controller from '../../../assets/controllers/bulk_delete_confirmation_controller.js';
import { mount, tick, stopAll } from '../support/mount.js';

const FIXTURE = `
  <div data-controller="bulk-delete-confirmation">
    <div id="m" data-bulk-delete-confirmation-target="modal"></div>
    <p data-bulk-delete-confirmation-target="message"></p>
    <span data-bulk-delete-confirmation-target="count"></span>
    <span data-bulk-delete-confirmation-target="entityLabel"></span>
    <div data-bulk-delete-confirmation-target="dependencies" class="d-none"><ul data-bulk-delete-confirmation-target="dependencyList"></ul></div>
    <div data-bulk-delete-confirmation-target="loading" class="d-none"></div>
    <div data-bulk-delete-confirmation-target="error" class="d-none"><span data-bulk-delete-confirmation-target="errorMessage"></span></div>
    <button type="button" data-bulk-delete-confirmation-target="cancelButton">Cancel</button>
    <button type="button" data-bulk-delete-confirmation-target="confirmButton">Delete</button>
  </div>`;

describe('bulk delete confirmation (#1597)', () => {
    afterEach(() => stopAll());

    const respond = (status) => {
        globalThis.fetch = async () => ({ ok: status === 200, status, statusText: 'x', json: async () => ({ dependencies: [] }) });
    };
    const open = async (status) => {
        respond(status);
        const { element, controller } = await mount('bulk-delete-confirmation', Controller, FIXTURE);
        controller.show({ count: 1, entityLabel: 'x', endpoint: '/e', ids: [1] });
        await tick();
        await tick();

        return element.querySelector('[data-bulk-delete-confirmation-target="confirmButton"]');
    };

    beforeEach(() => {
        document.body.innerHTML = '';
    });

    it('locks "Delete" when the dependency check is refused (403) — no delete without the right', async () => {
        expect((await open(403)).disabled).toBe(true);
    });

    it('locks "Delete" when the check fails (5xx): the impact is unknown', async () => {
        expect((await open(500)).disabled).toBe(true);
    });

    it('keeps "Delete" for a check that answers, and for an entity without a check (404)', async () => {
        expect((await open(200)).disabled).toBe(false);
        stopAll();
        expect((await open(404)).disabled).toBe(false);
    });
});
