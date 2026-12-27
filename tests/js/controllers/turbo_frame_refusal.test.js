import { describe, it, expect, afterEach, beforeEach, vi } from 'vitest';
import Controller from '../../../assets/controllers/turbo_controller.js';
import { mount, tick, stopAll } from '../support/mount.js';

const FIXTURE = '<div data-controller="turbo"><turbo-frame id="fa-form-modal"></turbo-frame></div><div id="plain"></div>';

function respond(target, statusCode, succeeded = false) {
    target.dispatchEvent(new CustomEvent('turbo:before-fetch-response', {
        bubbles: true,
        detail: { fetchResponse: { succeeded, statusCode, response: { status: statusCode, headers: new Headers() } } },
    }));
}

describe('a refused request in a dialog frame (#1657)', () => {
    beforeEach(() => { window.faToast = vi.fn(); });
    afterEach(() => stopAll());

    it('shows a message for 403 inside a turbo frame', async () => {
        await mount('turbo', Controller, FIXTURE);
        respond(document.querySelector('turbo-frame'), 403);
        await tick();
        expect(window.faToast).toHaveBeenCalledTimes(1);
    });

    it('stays quiet for a successful answer and for a plain page', async () => {
        await mount('turbo', Controller, FIXTURE);
        respond(document.querySelector('turbo-frame'), 200, true);
        respond(document.getElementById('plain'), 403);
        await tick();
        expect(window.faToast).not.toHaveBeenCalled();
    });
});
