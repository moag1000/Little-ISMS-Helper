import { describe, it, expect, beforeEach } from 'vitest';
import Controller from '../../../assets/controllers/gdpr_breach_wizard_controller.js';

// The breach wizard keeps its answers only in the tab (sessionStorage), never in localStorage
// that a second person on the same browser could read.
describe('gdpr breach wizard draft storage', () => {
    let wizard;
    beforeEach(() => {
        localStorage.clear();
        sessionStorage.clear();
        wizard = Object.create(Controller.prototype);
        wizard.wizardData = { personalDataInvolved: true, dataTypes: ['health'], scale: 'large' };
    });

    it('saves to sessionStorage only', () => {
        wizard.saveToLocalStorage();
        expect(sessionStorage.getItem('gdpr_wizard_data')).not.toBeNull();
        expect(localStorage.getItem('gdpr_wizard_data')).toBeNull();
        expect(wizard.loadFromLocalStorage()).toEqual(wizard.wizardData);
    });

    it('clearing also removes a draft left by an earlier version', () => {
        localStorage.setItem('gdpr_wizard_data', '{"dataTypes":["health"]}');
        wizard.saveToLocalStorage();
        wizard.clearLocalStorage();
        expect(sessionStorage.getItem('gdpr_wizard_data')).toBeNull();
        expect(localStorage.getItem('gdpr_wizard_data')).toBeNull();
    });
});
