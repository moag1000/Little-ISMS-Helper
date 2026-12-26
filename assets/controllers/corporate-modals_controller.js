import { Controller } from '@hotwired/stimulus';

/**
 * Stimulus controller for corporate structure modals
 * Handles showSetParentModal and showUpdateGovernanceModal
 */
export default class extends Controller {
    static values = {
        tenantId: Number,
        tenantName: String,
        governanceModel: String
    }

    /**
     * Show the Set Parent modal
     */
    showSetParent(event) {
        event.preventDefault();

        const tenantId = this.tenantIdValue;
        const tenantName = this.tenantNameValue;

        document.getElementById('subsidiaryId').value = tenantId;
        document.getElementById('subsidiaryName').value = tenantName;
        const setParentForm = document.getElementById('setParentForm');
        setParentForm.action = setParentForm.dataset.actionTemplate.replace('__ID__', tenantId);

        // Remove the subsidiary from parent options
        const parentSelect = document.getElementById('parentId');
        Array.from(parentSelect.options).forEach(option => {
            option.disabled = option.value == tenantId;
        });

        document.dispatchEvent(new CustomEvent('fa-modal:request-open', {
            bubbles: true,
            detail: { id: 'setParentModal' },
        }));
    }

    /**
     * Show the Update Governance modal
     */
    showUpdateGovernance(event) {
        event.preventDefault();

        const tenantId = this.tenantIdValue;
        const tenantName = this.tenantNameValue;
        const currentGovernance = this.governanceModelValue;

        document.getElementById('governanceTenantId').value = tenantId;
        document.getElementById('governanceTenantName').value = tenantName;
        const governanceForm = document.getElementById('updateGovernanceForm');
        governanceForm.action = governanceForm.dataset.actionTemplate.replace('__ID__', tenantId);

        // Set current governance as selected
        const select = document.getElementById('updateGovernanceModel');
        select.value = currentGovernance || '';

        // Update help text
        const helpText = document.getElementById('updateGovernanceHelp');
        if (window.governanceDescriptions) {
            helpText.textContent = window.governanceDescriptions[currentGovernance] || '';
        }

        document.dispatchEvent(new CustomEvent('fa-modal:request-open', {
            bubbles: true,
            detail: { id: 'updateGovernanceModal' },
        }));
    }
}
