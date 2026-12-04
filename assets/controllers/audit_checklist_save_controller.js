import { Controller } from '@hotwired/stimulus';
import { faT } from '../js/fa-i18n.js';
import { faToast } from '../js/fa-alerts.js';

/**
 * Audit Checklist Save Controller
 *
 * Collects all checklist-item state from the page (status-selects + textareas
 * marked with data-item-id + data-field) and POSTs as JSON to the save-route.
 *
 * Targets: button (the save trigger), status (state line: Unsaved / Saving / Saved / Not saved).
 * Saving stays a deliberate click (audit evidence); the state line only tells whether the page is saved.
 *
 * Values:
 *   - url: POST endpoint URL
 *   - csrfToken: CSRF token for the save action
 */
export default class extends Controller {
    static targets = ['button', 'status'];
    static values = {
        url: String,
        csrfToken: String,
    };

    connect() {
        this.onEdit = () => this.state('unsaved');
        this.element.addEventListener('input', this.onEdit);
        this.element.addEventListener('change', this.onEdit);
    }

    disconnect() {
        this.element.removeEventListener('input', this.onEdit);
        this.element.removeEventListener('change', this.onEdit);
    }

    state(name) {
        if (!this.hasStatusTarget) {
            return;
        }
        const texts = {
            unsaved: faT('autosave.unsaved'),
            saving: faT('autosave.saving'),
            saved: faT('autosave.saved'),
            failed: faT('autosave.failed'),
        };
        this.statusTarget.textContent = texts[name] ?? '';
        this.statusTarget.dataset.state = name;
    }

    async save(event) {
        event.preventDefault();
        this.state('saving');
        if (this.hasButtonTarget) {
            this.buttonTarget.disabled = true;
            this.originalText = this.buttonTarget.textContent;
            this.buttonTarget.textContent = '⏳ ' + (this.buttonTarget.dataset.savingText || faT('saving'));
        }

        const items = this.collectItems();

        try {
            const response = await fetch(this.urlValue, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ _token: this.csrfTokenValue, items }),
            });
            const payload = await response.json();
            if (response.ok) {
                this.state('saved');
                this.flash(payload.message || faT('saved'), 'success');
            } else {
                this.state('failed');
                this.flash(payload.error || faT('save_failed'), 'danger');
            }
        } catch (e) {
            this.state('failed');
            this.flash(`${faT('network_error')}: ${e.message}`, 'danger');
        } finally {
            if (this.hasButtonTarget) {
                this.buttonTarget.disabled = false;
                this.buttonTarget.textContent = this.originalText;
            }
        }
    }

    collectItems() {
        const itemsMap = new Map();

        // Status selects
        this.element.querySelectorAll('.status-select[data-item-id]').forEach((sel) => {
            const id = sel.dataset.itemId;
            this.ensureItem(itemsMap, id);
            itemsMap.get(id).verificationStatus = sel.value;
        });

        // Textareas with data-field
        this.element.querySelectorAll('textarea[data-item-id][data-field]').forEach((ta) => {
            const id = ta.dataset.itemId;
            const field = ta.dataset.field;
            this.ensureItem(itemsMap, id);
            itemsMap.get(id)[field] = ta.value;
        });

        // Compliance-score sliders (range inputs with id pattern compliance-score-{id})
        this.element.querySelectorAll('input[type="range"][id^="compliance-score-"]').forEach((sl) => {
            const id = sl.id.replace('compliance-score-', '');
            this.ensureItem(itemsMap, id);
            itemsMap.get(id).complianceScore = parseInt(sl.value, 10);
        });

        return Array.from(itemsMap.values());
    }

    ensureItem(map, id) {
        if (!map.has(id)) {
            map.set(id, { id: parseInt(id, 10) });
        }
    }

    flash(message, variant) {
        // Canonical: dispatch on window for fa_toast_controller (V4-FP-1).
        // Also dispatch on document for any legacy listeners.
        const detail = { message, variant, tone: variant, type: variant };
        window.dispatchEvent(new CustomEvent('fa-toast:show', { detail }));
        document.dispatchEvent(new CustomEvent('toast:show', { detail }));
        // No toast stack mounted (e.g. a page without base.html.twig): use the
        // Aurora toast helper directly.
        if (!document.querySelector('.fa-toast-stack') && !document.querySelector('.toast-container')) {
            faToast(message, variant);
        }
    }
}
