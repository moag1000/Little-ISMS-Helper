import { describe, it, expect, afterEach } from 'vitest';
import Controller from '../../../assets/controllers/modal_wizard_controller.js';
import { mount, tick, stopAll } from '../support/mount.js';

const step = (i, inner = '') => `<div class="fa-modal__wizard-step${i === 0 ? ' is-active' : ''}" data-modal-wizard-target="step">${inner}</div>`;
const pip = () => '<div class="fa-modal__wizard-pip" data-modal-wizard-target="pip"></div>';
const fixture = () => `
  <div data-controller="modal-wizard" data-modal-wizard-total-steps-value="3">
    ${pip()}${pip()}${pip()}
    ${step(0)}${step(1)}${step(2)}
    <button type="button" data-modal-wizard-target="backBtn"></button>
    <button type="button" data-modal-wizard-target="nextBtn"></button>
    <button type="submit" data-modal-wizard-target="submitBtn"></button>
  </div>`;

describe('modal wizard after a refused save (#1651)', () => {
    afterEach(() => stopAll());

    it('opens on the first step that holds a field error and marks the others', async () => {
        const withErr = fixture().replace(
            /(<div class="fa-modal__wizard-step" data-modal-wizard-target="step">)(<\/div>)/,
            '$1<ul class="fa-cyber-input__errors"><li>x</li></ul>$2',
        );
        const { element } = await mount('modal-wizard', Controller, withErr);
        await tick();
        const steps = element.querySelectorAll('[data-modal-wizard-target="step"]');
        expect(steps[1].classList.contains('is-active')).toBe(true);
        expect(steps[0].classList.contains('is-active')).toBe(false);
    });

    it('stays on step 1 when nothing was refused', async () => {
        const { element } = await mount('modal-wizard', Controller, fixture());
        await tick();
        expect(element.querySelectorAll('[data-modal-wizard-target="step"]')[0].classList.contains('is-active')).toBe(true);
    });
});
