import { describe, it, expect, afterEach, vi } from 'vitest';
import Controller from '../../../assets/controllers/async_job_controller.js';
import { mount, tick, stopAll } from '../support/mount.js';

const FIXTURE = `<div data-controller="async-job" data-async-job-status-url-value="/job/1/status"
    data-async-job-status-labels-value='{"succeeded":"Gelungen","running":"Läuft"}'>
    <span data-async-job-target="statusBadge">Ausstehend</span>
    <span data-async-job-target="statusMessage"></span>
</div>`;

describe('status of a background job (#1702)', () => {
    afterEach(() => { stopAll(); vi.restoreAllMocks(); });

    it('shows the status word of the page language, not the raw value', async () => {
        global.fetch = vi.fn().mockResolvedValue({ ok: true, status: 200, json: async () => ({ status: 'succeeded', message: 'fertig' }) });
        await mount('async-job', Controller, FIXTURE);
        await tick();
        await tick();
        expect(document.querySelector('[data-async-job-target="statusBadge"]').textContent).toBe('Gelungen');
    });
});
