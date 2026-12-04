import { Controller } from '@hotwired/stimulus';
import { faT } from '../js/fa-i18n.js';

/**
 * GDPR Data Breach Assessment Wizard Controller
 *
 * Multi-step wizard to guide non-technical users through GDPR Art. 33 assessment.
 * Determines if a data breach is reportable within 72 hours.
 *
 * Features:
 * - 4-step wizard with progress tracking
 * - Form state persistence via sessionStorage (gone with the tab, never shared between users of one browser)
 * - Automatic risk calculation
 * - Pre-fills incident form with results
 * - WCAG 2.1 AA keyboard navigation
 *
 * Usage:
 * <div data-controller="gdpr-breach-wizard">
 *     <button data-action="click->gdpr-breach-wizard#open">Start Wizard</button>
 * </div>
 */
export default class extends Controller {
    static targets = [
        'modal',
        'backdrop',
        'step1', 'step2', 'step3', 'step4',
        'progressBar',
        'progressText',
        'nextBtn',
        'backBtn',
        'personalDataYes', 'personalDataNo',
        'dataTypeCheckbox',
        'scaleRadio',
        'resultRiskLevel',
        'resultReportable',
        'resultRecommendation',
        'resultDeadline',
        'completeBtn'
    ];

    static values = {
        assessmentUrl: String
    };

    connect() {
        this.currentStep = 1;
        this.totalSteps = 4;
        this.wizardData = this.loadFromLocalStorage() || {
            personalDataInvolved: null,
            dataTypes: [],
            scale: null,
            assessment: null
        };

        // Load translations from DOM
        this.loadTranslations();

        // Bind keyboard handler
        this.boundHandleEscape = this.handleEscape.bind(this);

        // Connect external trigger button (outside controller scope)
        this.boundOpen = this.open.bind(this);
        const triggerBtn = document.getElementById('gdpr-wizard-trigger-btn');
        if (triggerBtn) {
            triggerBtn.addEventListener('click', this.boundOpen);
        }
    }

    /**
     * Load translations from DOM data attribute
     */
    loadTranslations() {
        const wizardElement = document.querySelector('.gdpr-wizard');
        if (wizardElement && wizardElement.dataset.translations) {
            try {
                this.translations = JSON.parse(wizardElement.dataset.translations);
            } catch (e) {
                this.translations = {};
            }
        } else {
            this.translations = {};
        }
    }

    disconnect() {
        document.removeEventListener('keydown', this.boundHandleEscape);

        // Cleanup external trigger button listener
        const triggerBtn = document.getElementById('gdpr-wizard-trigger-btn');
        if (triggerBtn && this.boundOpen) {
            triggerBtn.removeEventListener('click', this.boundOpen);
        }
    }

    /**
     * Open wizard modal
     *
     * Uses the fa-prefs-modal shell pattern: the outer element is both the
     * backdrop and the dialog wrapper; `.d-none` toggles visibility.
     */
    open(event) {
        if (event) event.preventDefault();

        // Reset wizard to step 1
        this.currentStep = 1;
        this.showStep(1);
        this.updateProgress();

        // Show modal (fa-prefs-modal shell pattern)
        this.modalTarget.classList.remove('d-none');
        document.body.style.overflow = 'hidden';

        // Enable ESC key handler
        document.addEventListener('keydown', this.boundHandleEscape);

        // Focus first element
        requestAnimationFrame(() => {
            const firstFocusable = this.modalTarget.querySelector('input, button');
            if (firstFocusable) firstFocusable.focus();
        });
    }

    /**
     * Close wizard modal
     */
    close(event) {
        if (event) event.preventDefault();

        this.modalTarget.classList.add('d-none');
        document.body.style.overflow = '';

        document.removeEventListener('keydown', this.boundHandleEscape);
    }

    /**
     * Close modal when the user clicks outside the container (on the backdrop).
     * Mirrors the fa-prefs-modal handleBackdropClick contract.
     */
    handleBackdropClick(event) {
        if (event.target === this.modalTarget) {
            this.close(event);
        }
    }

    /**
     * Handle ESC key to close modal
     */
    handleEscape(event) {
        if (event.key === 'Escape') {
            event.preventDefault();
            this.close();
        }
    }

    /**
     * Go to next step
     */
    next(event) {
        if (event) event.preventDefault();

        // Validate current step
        if (!this.validateStep(this.currentStep)) {
            return;
        }

        // Save current step data
        this.saveStepData(this.currentStep);

        // Check for early exit (Step 1: No personal data)
        if (this.currentStep === 1 && this.wizardData.personalDataInvolved === false) {
            this.showNotGdprBreach();
            return;
        }

        // Move to next step
        if (this.currentStep < this.totalSteps) {
            this.currentStep++;
            this.showStep(this.currentStep);
            this.updateProgress();

            // If step 4, calculate results
            if (this.currentStep === 4) {
                this.calculateResults();
            }
        }
    }

    /**
     * Go to previous step
     */
    back(event) {
        if (event) event.preventDefault();

        if (this.currentStep > 1) {
            this.currentStep--;
            this.showStep(this.currentStep);
            this.updateProgress();
        }
    }

    /**
     * Show specific step
     */
    showStep(stepNumber) {
        // Hide all steps
        [this.step1Target, this.step2Target, this.step3Target, this.step4Target].forEach(step => {
            step.classList.add('d-none');
        });

        // Show current step
        const stepTargets = [null, this.step1Target, this.step2Target, this.step3Target, this.step4Target];
        stepTargets[stepNumber]?.classList.remove('d-none');

        // Update navigation buttons
        this.backBtnTarget.classList.toggle('d-none', stepNumber === 1);
        this.nextBtnTarget.classList.toggle('d-none', stepNumber === 4);
        this.completeBtnTarget.classList.toggle('d-none', stepNumber !== 4);
    }

    /**
     * Update progress bar and text
     */
    updateProgress() {
        const percentage = (this.currentStep / this.totalSteps) * 100;
        this.progressBarTarget.style.width = `${percentage}%`;
        this.progressBarTarget.setAttribute('aria-valuenow', percentage);
        const stepOf = this.translations.step_of ?? '/';
        this.progressTextTarget.textContent = `${this.currentStep} ${stepOf} ${this.totalSteps}`;
    }

    /**
     * Validate current step
     */
    validateStep(stepNumber) {
        switch (stepNumber) {
            case 1:
                // Personal data involvement must be selected
                return this.personalDataYesTarget.checked || this.personalDataNoTarget.checked;
            case 2:
                // At least one data type must be selected - check checkboxes directly
                const checkedTypes = this.dataTypeCheckboxTargets.filter(cb => cb.checked);
                return checkedTypes.length > 0;
            case 3:
                // Scale must be selected - check radio buttons directly
                const selectedScale = this.scaleRadioTargets.find(radio => radio.checked);
                return selectedScale !== undefined;
            default:
                return true;
        }
    }

    /**
     * Save current step data to wizardData object
     */
    saveStepData(stepNumber) {
        switch (stepNumber) {
            case 1:
                this.wizardData.personalDataInvolved = this.personalDataYesTarget.checked;
                break;
            case 2:
                this.wizardData.dataTypes = Array.from(this.dataTypeCheckboxTargets)
                    .filter(cb => cb.checked)
                    .map(cb => cb.value);
                break;
            case 3:
                const selectedScale = this.scaleRadioTargets.find(radio => radio.checked);
                this.wizardData.scale = selectedScale ? selectedScale.value : null;
                break;
        }

        this.saveToLocalStorage();
    }

    /**
     * Show "Not a GDPR Breach" message and exit
     */
    showNotGdprBreach() {
        window.faToast(faT('gdpr_wizard.not_a_breach'), 'info');
        this.clearLocalStorage();
        this.close();
    }

    /**
     * Calculate risk assessment results
     */
    async calculateResults() {
        try {
            const response = await fetch(this.assessmentUrlValue, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    dataTypes: this.wizardData.dataTypes,
                    scale: this.wizardData.scale
                })
            });

            if (!response.ok) {
                throw new Error('Assessment calculation failed');
            }

            const assessment = await response.json();
            this.wizardData.assessment = assessment;
            this.saveToLocalStorage();

            this.displayResults(assessment);
        } catch (error) {
            window.faToast(faT('gdpr_wizard.error_calculating'), 'danger');
        }
    }

    /**
     * Display results in Step 4
     */
    displayResults(assessment) {
        // Risk level with Aurora status-pill tone
        const riskLevelText = this.getRiskLevelTranslation(assessment.risk_level);
        const riskLevelTone = this.getRiskLevelTone(assessment.risk_level);
        this.resultRiskLevelTarget.textContent = riskLevelText;
        this.resultRiskLevelTarget.className = `fa-status-pill fa-status-pill--${riskLevelTone} fa-status-pill--lg`;

        // Reportable status (translated)
        // Texts come from the template's data-translations (privacy domain).
        const yesText = this.translations.yes_reportable ?? '';
        const noText = this.translations.no_not_reportable ?? '';
        const reportableText = assessment.is_reportable ? yesText : noText;
        const reportableTone = assessment.is_reportable ? 'danger' : 'success';
        this.resultReportableTarget.textContent = reportableText;
        this.resultReportableTarget.className = `fa-status-pill fa-status-pill--${reportableTone} fa-status-pill--lg`;

        // Recommendation
        const recommendationText = this.getRecommendationTranslation(assessment.recommendation);
        this.resultRecommendationTarget.textContent = recommendationText;

        // 72h deadline (if reportable) — toggle the outer Aurora alert wrapper.
        // Use closest() for robustness against DOM nesting changes.
        const deadlineAlert = this.resultDeadlineTarget.closest('.gdpr-wizard__deadline');
        if (assessment.is_reportable) {
            const deadline = new Date();
            deadline.setHours(deadline.getHours() + 72);
            this.resultDeadlineTarget.textContent = deadline.toLocaleString();
            deadlineAlert?.classList.remove('d-none');
        } else {
            deadlineAlert?.classList.add('d-none');
        }
    }

    /**
     * Complete wizard and pre-fill incident form
     */
    completeWizard(event) {
        if (event) event.preventDefault();

        const assessment = this.wizardData.assessment;
        if (!assessment) {
            return;
        }

        // Pre-fill incident form fields
        this.prefillIncidentForm(assessment);

        // Clear localStorage
        this.clearLocalStorage();

        // Close wizard
        this.close();

        // Show success message
        this.showSuccessMessage();
    }

    /**
     * Pre-fill incident form with wizard results
     */
    prefillIncidentForm(assessment) {
        // Set severity based on risk level
        const severityField = document.getElementById('incident_severity');
        if (severityField) {
            const severityMap = {
                'very_high': 'critical',
                'high': 'high',
                'medium': 'medium',
                'low': 'low'
            };
            severityField.value = severityMap[assessment.risk_level] || 'medium';
            severityField.dispatchEvent(new Event('change'));
            this.markFieldAsAutoFilled(severityField);
        }

        // Set category to data_breach
        const categoryField = document.getElementById('incident_category');
        if (categoryField) {
            categoryField.value = 'data_breach';
            categoryField.dispatchEvent(new Event('change'));
            this.markFieldAsAutoFilled(categoryField);
        }

        // Set affected users count
        const affectedUsersField = document.getElementById('incident_affectedUsersCount');
        if (affectedUsersField && this.wizardData.scale) {
            const scaleMap = {
                'under_100': 50,
                '100_to_1000': 550,
                '1001_to_10000': 5500,
                'over_10000': 15000
            };
            affectedUsersField.value = scaleMap[this.wizardData.scale] || 0;
            this.markFieldAsAutoFilled(affectedUsersField);
        }

        // Add note to description
        const descriptionField = document.getElementById('incident_description');
        if (descriptionField && !descriptionField.value) {
            const riskText = this.getRiskLevelTranslation(assessment.risk_level);
            const reportableText = assessment.is_reportable
                ? faT('gdpr_wizard.note_reportable')
                : faT('gdpr_wizard.note_not_reportable');
            descriptionField.value = faT('gdpr_wizard.note', {
                '%risk%': riskText,
                '%reportable%': reportableText,
                '%score%': assessment.score,
            }) + '\n\n';
            this.markFieldAsAutoFilled(descriptionField);
        }
    }

    /**
     * Mark a field as auto-filled with fairy styling
     */
    markFieldAsAutoFilled(field) {
        if (!field) return;

        // Add fairy styling class
        field.classList.add('fairy-field-automatic');

        // Add helper text below the field
        const existingHelper = field.parentElement?.querySelector('.fairy-helper');
        if (!existingHelper) {
            const helper = document.createElement('small');
            helper.className = 'fairy-helper';
            helper.textContent = faT('gdpr_wizard.auto_filled_hint');
            field.parentElement?.appendChild(helper);
        }
    }

    /**
     * Show success message via the Aurora toast stack (window.faToast).
     * Falls back to a console log if the toast helper is unavailable.
     */
    showSuccessMessage() {
        const successTitle = faT('gdpr_wizard.success_title');
        const successText = faT('gdpr_wizard.success_text');
        if (typeof window.faToast === 'function') {
            window.faToast(`${successTitle} ${successText}`, 'success');
        }
    }

    /**
     * Get risk level translation
     */
    getRiskLevelTranslation(level) {
        const key = `risk_${level}`;
        return this.translations[key] || level;
    }

    /**
     * Get risk level Aurora status-pill tone
     * Maps risk severity → Aurora .fa-status-pill--* modifier.
     */
    getRiskLevelTone(level) {
        const tones = {
            'low': 'success',
            'medium': 'warning',
            'high': 'danger',
            'very_high': 'danger'
        };
        return tones[level] || 'neutral';
    }

    /**
     * Get recommendation translation
     */
    getRecommendationTranslation(recommendation) {
        const key = `recommendation_${recommendation}`;
        return this.translations[key] || recommendation;
    }

    /**
     * Save wizard data to localStorage with TTL
     */
    saveToLocalStorage() {
        try {
            const data = {
                ...this.wizardData,
                _timestamp: Date.now(),
                _ttl: 30 * 60 * 1000 // 30 minutes TTL
            };
            sessionStorage.setItem('gdpr_wizard_data', JSON.stringify(data));
        } catch (error) {
        }
    }

    /**
     * Load wizard data from localStorage with TTL check
     */
    loadFromLocalStorage() {
        try {
            const stored = sessionStorage.getItem('gdpr_wizard_data');
            if (!stored) return null;

            const data = JSON.parse(stored);

            // Check if data has expired
            if (data._timestamp && data._ttl) {
                const isExpired = Date.now() - data._timestamp > data._ttl;
                if (isExpired) {
                    this.clearLocalStorage();
                    return null;
                }
            }

            // Remove metadata before returning
            delete data._timestamp;
            delete data._ttl;

            return data;
        } catch (error) {
            return null;
        }
    }

    /**
     * Clear localStorage
     */
    clearLocalStorage() {
        try {
            sessionStorage.removeItem('gdpr_wizard_data');
            // Drafts of earlier versions lived in localStorage and survived the tab.
            localStorage.removeItem('gdpr_wizard_data');
        } catch (error) {
        }
    }
}
