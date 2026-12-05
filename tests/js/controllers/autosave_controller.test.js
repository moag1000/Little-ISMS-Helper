import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import Controller from '../../../assets/controllers/autosave_controller.js';
import { mount, tick, stopAll } from '../support/mount.js';

const FIXTURE = `
  <form method="post" action="/profile/reminder-settings" data-controller="autosave" data-autosave-delay-value="50">
    <input type="hidden" name="_token" value="t">
    <input type="checkbox" name="digest" value="1" id="c">
    <span data-autosave-target="status"></span>
    <button type="submit">Save</button>
  </form>`;

describe('autosave controller', () => {
    let fetchMock;
    beforeEach(() => {
        fetchMock = vi.fn().mockResolvedValue({ ok: true, status: 204 });
        globalThis.fetch = fetchMock;
    });
    afterEach(() => stopAll());

    const change = (el) => el.querySelector('#c').dispatchEvent(new Event('change', { bubbles: true }));
    const wait = (ms) => new Promise((r) => setTimeout(r, ms));

    it('keeps the save button and marks the post as autosave', async () => {
        const { element } = await mount('autosave', Controller, FIXTURE);
        expect(element.querySelector('button[type="submit"]')).not.toBeNull();
        expect(element.querySelector('input[name="_autosave"]').value).toBe('1');
    });

    it('debounces, posts once and shows the saved state', async () => {
        const { element } = await mount('autosave', Controller, FIXTURE);
        change(element); change(element);
        await wait(120);
        expect(fetchMock).toHaveBeenCalledTimes(1);
        const [url, init] = fetchMock.mock.calls[0];
        expect(url).toContain('/profile/reminder-settings');
        expect(init.method).toBe('POST');
        expect(element.querySelector('[data-autosave-target="status"]').dataset.state).toBe('saved');
    });

    it('a failed save is visible, never silent', async () => {
        fetchMock.mockResolvedValue({ ok: false, status: 500 });
        const { element } = await mount('autosave', Controller, FIXTURE);
        change(element);
        await wait(120);
        expect(element.querySelector('[data-autosave-target="status"]').dataset.state).toBe('failed');
    });

    it('flushes at once before a Turbo visit instead of waiting out the debounce', async () => {
        const { element } = await mount('autosave', Controller, FIXTURE);
        change(element);
        document.dispatchEvent(new Event('turbo:before-visit'));
        await tick();
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('sends a beacon when the tab closes inside the debounce window', async () => {
        const beacon = vi.fn().mockReturnValue(true);
        navigator.sendBeacon = beacon;
        const { element } = await mount('autosave', Controller, FIXTURE);
        change(element);
        window.dispatchEvent(new Event('pagehide'));
        expect(beacon).toHaveBeenCalledTimes(1);
        expect(fetchMock).not.toHaveBeenCalled();
    });
});
