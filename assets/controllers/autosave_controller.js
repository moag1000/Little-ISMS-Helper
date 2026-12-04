import { Controller } from '@hotwired/stimulus';
import { faT } from '../js/fa-i18n.js';

/**
 * Autosave for pure SETTINGS forms (profile reminders, Alva companion) — the one mechanism.
 *
 * Only for forms that describe a state and have no effect on evidence: no approval, no lifecycle
 * step, no value that needs a reason. Those stay a deliberate click (audit log: one entry per
 * deliberate change). The controller is mounted by hand, never globally.
 *
 * - Debounced POST of the form (`_autosave=1` marks it; the server answers 204 without a flash).
 * - The debounce window is a loss window, so it is flushed at once on `turbo:before-visit`
 *   and, when the tab closes, with `sendBeacon` (the CSRF token travels as a form field).
 * - The state "Speichert / Gespeichert / Nicht gespeichert" is always visible; a failure is never silent.
 * - The save button stays: without JavaScript the form submits as before.
 * - A save that fails keeps the form dirty; the next change or the button tries again.
 */
export default class extends Controller {
    static targets = ['status'];
    static values = { delay: { type: Number, default: 800 } };

    connect() {
        this.timer = null;
        this.running = false;
        this.again = false;
        this.onInput = (e) => this.#schedule(e);
        this.element.addEventListener('input', this.onInput);
        this.element.addEventListener('change', this.onInput);
        this.onVisit = () => this.#flush();
        document.addEventListener('turbo:before-visit', this.onVisit);
        this.onHide = () => this.#beacon();
        window.addEventListener('pagehide', this.onHide);
        this.#marker();
    }

    disconnect() {
        this.element.removeEventListener('input', this.onInput);
        this.element.removeEventListener('change', this.onInput);
        document.removeEventListener('turbo:before-visit', this.onVisit);
        window.removeEventListener('pagehide', this.onHide);
        clearTimeout(this.timer);
    }

    #marker() {
        if (!this.element.querySelector('input[name="_autosave"]')) {
            const marker = document.createElement('input');
            marker.type = 'hidden';
            marker.name = '_autosave';
            marker.value = '1';
            this.element.appendChild(marker);
        }
    }

    #schedule(event) {
        if (event.target.closest?.('[data-autosave-off]')) {
            return;
        }
        clearTimeout(this.timer);
        this.#state('dirty');
        this.timer = setTimeout(() => this.save(), this.delayValue);
    }

    #flush() {
        if (this.timer) {
            clearTimeout(this.timer);
            this.timer = null;
            this.save();
        }
    }

    #beacon() {
        if (!this.timer || !this.element.checkValidity()) {
            return;
        }
        clearTimeout(this.timer);
        this.timer = null;
        navigator.sendBeacon?.(this.element.action, new FormData(this.element));
    }

    async save() {
        this.timer = null;
        if (this.running) {
            this.again = true;
            return;
        }
        if (!this.element.checkValidity()) {
            this.#state('failed');
            return;
        }
        this.running = true;
        this.#state('saving');
        try {
            const response = await fetch(this.element.action, {
                method: 'POST',
                body: new FormData(this.element),
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                redirect: 'manual',
            });
            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }
            this.#state('saved');
        } catch (error) {
            this.#state('failed');
        } finally {
            this.running = false;
            if (this.again) {
                this.again = false;
                this.save();
            }
        }
    }

    #state(name) {
        if (!this.hasStatusTarget) {
            return;
        }
        const texts = { dirty: '', saving: faT('autosave.saving'), saved: faT('autosave.saved'), failed: faT('autosave.failed') };
        this.statusTarget.textContent = texts[name] ?? '';
        this.statusTarget.dataset.state = name;
    }
}
