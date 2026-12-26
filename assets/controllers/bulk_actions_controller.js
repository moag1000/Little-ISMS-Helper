import { Controller } from '@hotwired/stimulus';
import { faT } from '../js/fa-i18n.js';
import { faConfirm, faPrompt } from '../js/fa-alerts.js';

/**
 * Bulk Actions Controller — canonical Aurora bulk-action-bar (per
 * docs/design_system/sections/feedback-systems.html §175-255).
 *
 * Usage (canonical Aurora v4 BEM — see docs/design_system/sections/generics-extra.html#bulk-action-bar):
 *   <div data-controller="bulk-actions" data-bulk-actions-endpoint-value="/asset">
 *     <table class="table-bulk-selectable">
 *       <thead><tr>
 *         <th class="bulk-select-column">
 *           <input type="checkbox" data-action="bulk-actions#selectAll"
 *                  data-bulk-actions-target="selectAllCheckbox">
 *         </th>...
 *       </tr></thead>
 *       <tbody><tr>
 *         <td class="bulk-select-column">
 *           <input type="checkbox" data-bulk-actions-target="item" value="1"
 *                  data-action="bulk-actions#selectItem">
 *         </td>...
 *       </tr></tbody>
 *     </table>
 *
 *     <div class="fa-bulk-bar" hidden role="region" aria-live="polite"
 *          data-bulk-actions-target="actionBar">
 *       <div class="fa-bulk-bar__count">
 *         <span class="fa-bulk-bar__count-num" data-bulk-actions-target="count">0</span>
 *         <span class="fa-bulk-bar__count-label">ausgewählt</span>
 *       </div>
 *       <div class="fa-bulk-bar__divider"></div>
 *       <div class="fa-bulk-bar__actions">
 *         <button class="fa-bulk-btn">…</button>
 *         <button class="fa-bulk-btn fa-bulk-btn--success">Approven</button>
 *         <button class="fa-bulk-btn fa-bulk-btn--danger"
 *                 data-action="click->bulk-actions#bulkDelete">Löschen</button>
 *       </div>
 *       <div class="fa-bulk-bar__divider"></div>
 *       <button class="fa-bulk-bar__close" aria-label="Auswahl aufheben"
 *               data-action="click->bulk-actions#deselectAll"><i class="fa-icon fa-icon--ui-close"></i></button>
 *     </div>
 *   </div>
 *
 *   Brand variant (hero lists: risk, document): add class `fa-bulk-bar--brand`.
 *   Loading state: add class `is-loading` to the active button.
 *
 * Targets:
 *   item                <input type="checkbox"> per row
 *   actionBar / bar     `.fa-bulk-bar` element to show/hide via [hidden] attribute
 *   count               `.fa-bulk-bar__count-num` — shows selected count
 *   selectAllCheckbox   header `<thead>` master checkbox
 *
 * Public API:
 *   ctrl.selectedIds()       → ['1','7','42']  (canonical name)
 *   ctrl.getSelectedIds()    → alias of selectedIds() for legacy callers
 *   ctrl.getSelectedItems()  → checked input nodes
 */
export default class extends Controller {
    static targets = ['item', 'actionBar', 'bar', 'count', 'selectAllCheckbox', 'tagPicker', 'tagCheckbox'];
    static values = {
        endpoint: String,
        csrfToken: { type: String, default: '' },
        // Labels (translated in the template; empty → faT('bulk_actions.*'))
        entityLabel: { type: String, default: '' },
        deleteSuccess: { type: String, default: '' },
        deleteError: { type: String, default: '' },
        exportSuccess: { type: String, default: '' },
        exportError: { type: String, default: '' },
        tagPrompt: { type: String, default: '' },
        tagSuccess: { type: String, default: '' },
        tagError: { type: String, default: '' },
        statusChangeSuccess: { type: String, default: '' },
        statusChangePartial: { type: String, default: '' },
        statusChangeError: { type: String, default: '' },
        // Applicability change (SoA)
        applicabilityUrl: { type: String, default: '' },
        applicabilityCsrfToken: { type: String, default: '' },
        // WS-5 Tag-Apply mode (tag_mode = true in _bulk_action_bar.html.twig)
        entityClass: { type: String, default: '' },
        tagAddUrl: { type: String, default: '' },
        tagRemoveUrl: { type: String, default: '' },
        exportUrl: { type: String, default: '' }
    };

    label(name, count = null) {
        const n = count === null ? {} : { '%count%': count };
        const fallback = {
            entityLabel: () => faT('bulk_actions.items'),
            deleteSuccess: () => faT('bulk_actions.delete_success', n),
            deleteError: () => faT('bulk_actions.delete_error'),
            exportSuccess: () => faT('bulk_actions.export_success'),
            exportError: () => faT('bulk_actions.export_error'),
            tagPrompt: () => faT('bulk_actions.tag_prompt'),
            tagSuccess: () => faT('bulk_actions.tag_success'),
            tagError: () => faT('bulk_actions.tag_error'),
            statusChangeSuccess: () => faT('bulk_actions.status_change_success', n),
            statusChangePartial: () => faT('bulk_actions.status_change_partial'),
            statusChangeError: () => faT('bulk_actions.status_change_error'),
        };
        return this[`${name}Value`] || fallback[name]();
    }

    connect() {
        // No teleport — the bar stays inside the controller's DOM scope so
        // Stimulus action bindings remain valid. CSS-based stacking-context
        // escape: .fa-bulk-bar uses position:fixed + isolation:isolate +
        // will-change:transform so it renders above ancestor card transforms
        // without leaving the controller subtree.
        const bar = this.hasActionBarTarget ? this.actionBarTarget : (this.hasBarTarget ? this.barTarget : null);
        if (bar) {
            this._bar = bar;
            // Cache the CSRF token from the bar's data attribute.
            // (data-bulk-actions-csrf-token on the bar element, set by _bulk_action_bar.html.twig).
            if (!this.csrfTokenValue && bar.dataset.bulkActionsCsrfToken) {
                this._csrfToken = bar.dataset.bulkActionsCsrfToken;
            }
            // Assignee list for the bulk "assign" action (set only when the
            // bar offers it): GET → { assignees: [{ id, label }] }.
            this._assigneesUrl = bar.dataset.bulkActionsAssigneesUrl || '';
        }
        this.updateActionBar();
    }

    /**
     * Returns the CSRF token for bulk-action POSTs (OWASP A01 / ISO 27001 Cl. 7.5.3).
     * Reads from Stimulus value first, then from bar data attribute cache.
     */
    _getCsrfToken() {
        return this.csrfTokenValue || this._csrfToken || '';
    }

    disconnect() {
        this._bar = null;
    }

    selectAll(event) {
        const checked = event.target.checked;
        this.itemTargets.forEach(item => {
            item.checked = checked;
        });
        this.updateActionBar();
    }

    selectItem(event) {
        this.updateActionBar();

        // Update "select all" checkbox state
        if (this.hasSelectAllCheckboxTarget) {
            const allChecked = this.itemTargets.every(item => item.checked);
            const someChecked = this.itemTargets.some(item => item.checked);

            this.selectAllCheckboxTarget.checked = allChecked;
            this.selectAllCheckboxTarget.indeterminate = someChecked && !allChecked;
        }
    }

    updateActionBar() {
        const selectedCount = this.getSelectedItems().length;

        // Mark selected rows (Aurora fa-table / legacy tables alike).
        this.itemTargets.forEach(item => {
            item.closest('tr')?.classList.toggle('fa-table__row--selected', item.checked);
        });

        if (selectedCount > 0) {
            this.showActionBar(selectedCount);
        } else {
            this.hideActionBar();
        }
    }

    /**
     * Resolve the bar element. Prefer cached ref (set in connect() before the
     * body-teleport, since Stimulus targets resolve only inside controller
     * scope). Fallback to live target lookup for callers before connect().
     */
    _barElement() {
        if (this._bar) return this._bar;
        if (this.hasBarTarget) return this.barTarget;
        if (this.hasActionBarTarget) return this.actionBarTarget;
        return null;
    }

    /**
     * A bar without any action for this role (the template renders only the
     * allowed ones) must not appear at all — only "N selected" and a close
     * button would be left. Row selection itself stays possible.
     */
    _barHasActions(bar) {
        return bar.querySelector('[data-action*="bulk-actions#"]:not([data-action*="deselectAll"]), [data-bs-toggle="dropdown"]') !== null;
    }

    showActionBar(count) {
        const bar = this._barElement();
        if (bar) {
            bar.hidden = !this._barHasActions(bar);

            // Update count
            if (this.hasCountTarget) {
                this.countTarget.textContent = count;
            }
        }
    }

    hideActionBar() {
        const bar = this._barElement();
        if (bar) {
            bar.hidden = true;
        }
    }

    getSelectedItems() {
        return this.itemTargets.filter(item => item.checked);
    }

    /**
     * Canonical public API — returns array of values for checked items.
     * Spec: feedback-systems.html §"Public method: selectedIds()".
     */
    selectedIds() {
        return this.getSelectedItems().map(item => item.value);
    }

    /** Alias for legacy callers — prefer selectedIds(). */
    getSelectedIds() {
        return this.selectedIds();
    }

    /** Canonical recount/visibility update — alias of updateActionBar(). */
    update() {
        this.updateActionBar();
    }

    async bulkDelete(event) {
        event.preventDefault();

        const ids = this.selectedIds();

        if (ids.length === 0) {
            return;
        }

        // Get entity label from value
        const entityLabel = this.label('entityLabel');

        // Get confirmation modal controller
        const confirmModal = document.getElementById('bulkDeleteModal');
        if (!confirmModal) {
            // Fallback to simple confirm if modal not available
            const confirmed = await faConfirm(faT('bulk_actions.confirm_delete', { '%count%': ids.length, '%entity%': entityLabel }), { tone: 'danger' });
            if (!confirmed) {
                return;
            }
        } else {
            const confirmController = this.application.getControllerForElementAndIdentifier(
                confirmModal,
                'bulk-delete-confirmation'
            );

            // Show confirmation dialog with dependency check
            const confirmed = await confirmController.show({
                count: ids.length,
                entityLabel: entityLabel,
                endpoint: this.endpointValue + '/bulk-delete-check',
                ids: ids
            });

            if (!confirmed) {
                return;
            }
        }

        try {
            const csrfToken = this._getCsrfToken();
            const response = await fetch(this.endpointValue + '/bulk-delete', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(csrfToken ? { 'X-CSRF-Token': csrfToken } : {}),
                },
                body: JSON.stringify({ ids, _token: csrfToken })
            });

            const result = await response.json().catch(() => ({}));
            if (!response.ok) {
                const reason = (result.errors && result.errors[0]) || result.error || faT('error_status', { '%status%': response.status });
                throw new Error(reason);
            }

            // Partial success (some ids rejected server-side): report and
            // reload so the list shows exactly what is left.
            if (Array.isArray(result.errors) && result.errors.length > 0) {
                this.showToast(`${this.label('deleteError')}: ${result.errors.join('; ')}`, 'warning');
                this.hideActionBar();
                setTimeout(() => window.location.reload(), 1500);
                return;
            }

            // Show success toast
            const successMsg = this.label('deleteSuccess', result.deleted ?? ids.length)
                .replace('%count%', result.deleted ?? ids.length)
                .replace('%entity%', entityLabel);
            this.showToast(successMsg, 'success');

            // Remove rows from DOM with fairy magic animation
            this.getSelectedItems().forEach(item => {
                const row = item.closest('tr');
                if (row) {
                    // Add fairy completion flash before fading out
                    row.classList.add('fairy-bulk-complete');
                    setTimeout(() => {
                        row.style.opacity = '0';
                        row.style.transition = 'opacity 0.3s ease-out';
                        setTimeout(() => row.remove(), 300);
                    }, 400);
                }
            });

            // Reset action bar
            this.hideActionBar();

            // Optionally reload page if no rows left
            const remainingRows = this.element.querySelectorAll('tbody tr').length - ids.length;
            if (remainingRows === 0) {
                setTimeout(() => window.location.reload(), 500);
            }

        } catch (error) {
            this.showToast(`${this.label('deleteError')}: ${error.message}`, 'error');
        }
    }

    async bulkExport(event) {
        event.preventDefault();

        const ids = this.selectedIds();

        if (ids.length === 0) {
            return;
        }

        try {
            const response = await fetch(this.endpointValue + '/bulk-export', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ ids, _token: this._getCsrfToken() })
            });

            if (!response.ok) {
                throw new Error(faT('error_status', { '%status%': response.status }));
            }

            const blob = await response.blob();
            const url = window.URL.createObjectURL(blob);

            // Derive filename from server's Content-Disposition (correct extension).
            // Fallback: extension from Content-Type, else .csv (BulkActionTrait default).
            let filename = `export-${Date.now()}.csv`;
            const cd = response.headers.get('Content-Disposition') || '';
            const m = cd.match(/filename="?([^";]+)"?/i);
            if (m && m[1]) {
                filename = m[1];
            } else {
                const ct = (response.headers.get('Content-Type') || '').toLowerCase();
                if (ct.includes('spreadsheetml') || ct.includes('xlsx')) {
                    filename = `export-${Date.now()}.xlsx`;
                }
            }

            const a = document.createElement('a');
            a.href = url;
            a.download = filename;
            document.body.appendChild(a);
            a.click();
            window.URL.revokeObjectURL(url);
            a.remove();

            // The server skips documents whose PDF cannot be rendered and names them here.
            const skipped = (response.headers.get('X-Documents-Skipped') || '').split(',').filter(Boolean);
            if (skipped.length > 0) {
                this.showToast(faT('bulk_actions.export_skipped', { '%count%': skipped.length, '%names%': skipped.join(', ') }), 'warning');
            } else {
                this.showToast(this.label('exportSuccess'), 'success');
            }

        } catch (error) {
            this.showToast(this.label('exportError'), 'error');
        }
    }

    async bulkTag(event) {
        event.preventDefault();

        const ids = this.selectedIds();

        if (ids.length === 0) {
            return;
        }

        // Native prompt() is banned as UX — use the Aurora dialog.
        const tag = await faPrompt(this.label('tagPrompt'), { required: true, maxlength: 64 });

        if (!tag) {
            return;
        }

        try {
            const response = await fetch(this.endpointValue + '/bulk-tag', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ ids, tag })
            });

            if (!response.ok) {
                throw new Error(faT('error_status', { '%status%': response.status }));
            }

            this.showToast(this.label('tagSuccess'), 'success');

            // Optionally reload the page
            setTimeout(() => window.location.reload(), 1000);

        } catch (error) {
            this.showToast(this.label('tagError'), 'error');
        }
    }

    /**
     * Bulk status-change action.
     * Button must carry: data-target-status="approved" (or another valid status).
     * Wired via: data-action="click->bulk-actions#bulkStatusChange"
     */
    async bulkStatusChange(event) {
        event.preventDefault();

        const ids = this.selectedIds();
        if (ids.length === 0) {
            return;
        }

        const newStatus = event.currentTarget.dataset.targetStatus;
        if (!newStatus) {
            this.showToast(this.label('statusChangeError'), 'error');
            return;
        }

        try {
            const response = await fetch(this.endpointValue + '/bulk-status-change', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ ids, newStatus, _token: this._getCsrfToken() })
            });

            const payload = await response.json();

            if (!response.ok && !payload.ok) {
                throw new Error(payload.error || this.label('statusChangeError'));
            }

            const changed = payload.changed ?? 0;
            const rejected = payload.rejected ?? [];

            if (rejected.length > 0) {
                // Partial success — surface non-blocking notice
                const msg = this.label('statusChangePartial')
                    .replace('%changed%', changed)
                    .replace('%rejected%', rejected.length);
                this.showToast(msg, 'warning');
            } else {
                const msg = this.label('statusChangeSuccess', changed).replace('%count%', changed);
                this.showToast(msg, 'success');
            }

            // Reload page so status pills reflect the new state
            setTimeout(() => window.location.reload(), 800);

        } catch (error) {
            this.showToast(this.label('statusChangeError') + ': ' + error.message, 'error');
        }
    }

    /**
     * Bulk applicability change (SoA only).
     * Button must carry: data-applicable-value="1" (applicable) or "0" (N/A).
     * Wired via: data-action="click->bulk-actions#bulkApplicabilityChange"
     * Requires data-bulk-actions-applicability-url-value and
     *           data-bulk-actions-applicability-csrf-token-value on the controller element.
     * Submits a hidden form POST to preserve server-side CSRF validation.
     */
    bulkApplicabilityChange(event) {
        event.preventDefault();

        const ids = this.selectedIds();
        if (ids.length === 0) {
            return;
        }

        const applicableValue = event.currentTarget.dataset.applicableValue;
        if (applicableValue === undefined) {
            return;
        }

        const actionUrl = this.applicabilityUrlValue;
        const csrfToken = this.applicabilityCsrfTokenValue;

        if (!actionUrl) {
            console.error('bulk-actions: applicabilityUrl value is not set');
            return;
        }

        // Build a transient hidden form and submit it (server expects form POST + CSRF)
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = actionUrl;

        const tokenInput = document.createElement('input');
        tokenInput.type = 'hidden';
        tokenInput.name = '_token';
        tokenInput.value = csrfToken;
        form.appendChild(tokenInput);

        const applicableInput = document.createElement('input');
        applicableInput.type = 'hidden';
        applicableInput.name = 'applicable';
        applicableInput.value = applicableValue;
        form.appendChild(applicableInput);

        // The server requires a non-empty reason when applicable=0 (N/A).
        // For the quick-bar we use the caller-supplied default reason from
        // data-applicable-reason or fall back to a generic placeholder so the
        // bulk-operation proceeds without an extra prompt.
        const defaultReason = event.currentTarget.dataset.applicableReason || '';
        const reasonInput = document.createElement('input');
        reasonInput.type = 'hidden';
        reasonInput.name = 'reason';
        reasonInput.value = defaultReason;
        form.appendChild(reasonInput);

        ids.forEach(id => {
            const idInput = document.createElement('input');
            idInput.type = 'hidden';
            idInput.name = 'control_ids[]';
            idInput.value = id;
            form.appendChild(idInput);
        });

        document.body.appendChild(form);
        form.submit();
    }

    /**
     * Bulk assign — sets the responsible person (Risk: riskOwner, Asset:
     * ownerUser, Training: trainerUser) of every selected row via the
     * entity's POST {endpoint}/bulk-assign (CSRF, tenant + `edit` voter
     * checks and AuditLogger::logBulk server-side). The assignee is picked in
     * an Aurora select dialog fed by GET /bulk/assignees.
     */
    async bulkAssign(event) {
        event?.preventDefault?.();

        const ids = this.selectedIds();
        if (ids.length === 0 || !this._assigneesUrl) {
            return;
        }

        try {
            const listResponse = await fetch(this._assigneesUrl, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!listResponse.ok) {
                throw new Error(faT('error_status', { '%status%': listResponse.status }));
            }
            const { assignees = [] } = await listResponse.json();
            if (assignees.length === 0) {
                this.showToast(faT('bulk_actions.assign_no_assignees'), 'warning');
                return;
            }

            const choices = assignees.map((a) => ({ value: a.id, label: a.label }));
            const message = faT('bulk_actions.assign_prompt', { '%count%': ids.length });
            const assigneeId = await faPrompt(message, { choices, required: true });
            if (!assigneeId) {
                return;
            }

            const response = await fetch(this.endpointValue + '/bulk-assign', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ ids, assignee_id: Number(assigneeId), _token: this._getCsrfToken() }),
            });
            const payload = await response.json().catch(() => ({}));
            if (!response.ok || payload.ok === false) {
                const reason = payload.error === 'assignee_inactive'
                    ? faT('bulk_actions.assign_inactive')
                    : (response.status === 403 ? faT('forbidden') : faT('bulk_actions.assign_error'));
                this.showToast(reason, 'error');
                return;
            }

            const changed = payload.changed ?? 0;
            const rejected = (payload.rejected ?? []).length;
            if (rejected > 0) {
                this.showToast(faT('bulk_actions.assign_partial', { '%changed%': changed, '%rejected%': rejected }), 'warning');
            } else {
                this.showToast(faT('bulk_actions.assign_success', { '%count%': changed }), 'success');
            }
            setTimeout(() => window.location.reload(), 800);
        } catch (error) {
            this.showToast(faT('bulk_actions.assign_error'), 'error');
        }
    }

    /**
     * Bulk "Review bestätigen" — confirms the periodic review of every
     * selected row via POST {endpoint}/bulk-review (risk, soa, document,
     * supplier). Server side: CSRF, ROLE_MANAGER, module gate, tenant scope,
     * `edit` voter and one AuditLogger::logBulk batch; the next review date
     * follows the record type's existing schedule (PeriodicReviewService).
     */
    async bulkReview(event) {
        event?.preventDefault?.();

        const ids = this.selectedIds();
        if (ids.length === 0) {
            return;
        }

        const confirmed = await faConfirm(faT('bulk_actions.review_confirm', { '%count%': ids.length }), {
            title: faT('bulk_actions.review_title'),
            confirmLabel: faT('bulk_actions.review_submit'),
        });
        if (!confirmed) {
            return;
        }

        const button = event?.currentTarget;
        button?.classList.add('is-loading');
        try {
            const response = await fetch(this.endpointValue + '/bulk-review', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ ids, _token: this._getCsrfToken() }),
            });
            const payload = await response.json().catch(() => ({}));
            const changed = payload.changed ?? 0;
            const rejected = (payload.rejected ?? []).length;

            if (changed === 0) {
                const reason = response.status === 403
                    ? faT('forbidden')
                    : (rejected > 0 ? faT('bulk_actions.review_none', { '%rejected%': rejected }) : faT('bulk_actions.review_error'));
                this.showToast(reason, 'error');
                return;
            }
            if (rejected > 0) {
                this.showToast(faT('bulk_actions.review_partial', { '%changed%': changed, '%rejected%': rejected }), 'warning');
            } else {
                this.showToast(faT('bulk_actions.review_success', { '%count%': changed }), 'success');
            }
            setTimeout(() => window.location.reload(), 800);
        } catch (error) {
            this.showToast(faT('bulk_actions.review_error'), 'error');
        } finally {
            button?.classList.remove('is-loading');
        }
    }

    /**
     * WS-5 Tag-Apply mode — open the inline tag-picker for adding tags.
     * Sets a data attribute on the picker so submitTagApply knows which URL to use.
     */
    openTagAdd(event) {
        event.preventDefault();
        const picker = this.hasTagPickerTarget ? this.tagPickerTarget : null;
        if (!picker) return;
        picker.dataset.tagMode = 'add';
        picker.hidden = false;
        // Uncheck all tag checkboxes for a clean slate
        if (this.hasTagCheckboxTarget) {
            this.tagCheckboxTargets.forEach(cb => { cb.checked = false; });
        }
    }

    /**
     * WS-5 Tag-Apply mode — open the inline tag-picker for removing tags.
     */
    openTagRemove(event) {
        event.preventDefault();
        const picker = this.hasTagPickerTarget ? this.tagPickerTarget : null;
        if (!picker) return;
        picker.dataset.tagMode = 'remove';
        picker.hidden = false;
        if (this.hasTagCheckboxTarget) {
            this.tagCheckboxTargets.forEach(cb => { cb.checked = false; });
        }
    }

    /**
     * WS-5 Tag-Apply mode — submit selected tags to the backend.
     * Uses tagAddUrlValue or tagRemoveUrlValue depending on picker mode,
     * falling back to the TagController /admin/tags/bulk/{entityClass} endpoint
     * when no explicit URL is provided.
     *
     * The backend (TagController::bulkApply) expects:
     *   Content-Type: application/json
     *   X-CSRF-Token: <token>
     *   body: { entity_ids: [...], tag_ids: [...] }
     */
    async submitTagApply(event) {
        event.preventDefault();

        const ids = this.selectedIds();
        if (ids.length === 0) return;

        const picker = this.hasTagPickerTarget ? this.tagPickerTarget : null;
        const mode = picker?.dataset.tagMode ?? 'add';

        // Collect checked tag IDs from the picker checkboxes
        const tagIds = this.hasTagCheckboxTarget
            ? this.tagCheckboxTargets.filter(cb => cb.checked).map(cb => cb.value)
            : [];

        if (tagIds.length === 0) {
            this.showToast(faT('bulk_actions.no_tags_selected'), 'warning');
            return;
        }

        // Resolve submit URL: explicit value → fallback to TagController endpoint
        let url = (mode === 'remove' ? this.tagRemoveUrlValue : this.tagAddUrlValue) || '';
        if (!url && this.entityClassValue) {
            // Short class name (e.g. "Asset") extracted from FQCN for the route param
            const shortClass = this.entityClassValue.split('\\').pop();
            url = `/${document.documentElement.lang || 'de'}/admin/tags/bulk/${encodeURIComponent(shortClass)}`;
        }

        if (!url) {
            this.showToast(this.label('tagError'), 'error');
            return;
        }

        const csrfToken = this._getCsrfToken();

        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(csrfToken ? { 'X-CSRF-Token': csrfToken } : {}),
                },
                body: JSON.stringify({ entity_ids: ids.map(Number), tag_ids: tagIds.map(Number) }),
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            this.showToast(this.label('tagSuccess'), 'success');
            this.closeTagPicker();
            setTimeout(() => window.location.reload(), 800);

        } catch (error) {
            this.showToast(this.label('tagError') + ': ' + error.message, 'error');
        }
    }

    /**
     * WS-5 Tag-Apply mode — close the inline tag-picker without submitting.
     */
    closeTagPicker(event) {
        if (event) event.preventDefault();
        const picker = this.hasTagPickerTarget ? this.tagPickerTarget : null;
        if (picker) {
            picker.hidden = true;
            delete picker.dataset.tagMode;
        }
    }

    deselectAll() {
        this.itemTargets.forEach(item => {
            item.checked = false;
        });

        if (this.hasSelectAllCheckboxTarget) {
            this.selectAllCheckboxTarget.checked = false;
            this.selectAllCheckboxTarget.indeterminate = false;
        }

        this.updateActionBar();
    }

    showToast(message, type) {
        // Dispatch custom event for toast
        document.dispatchEvent(new CustomEvent('toast:show', {
            detail: { message, type }
        }));
    }
}
