import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['toggleable', 'content', 'expandIcon', 'filterPanel'];
    static classes = ['hidden'];

    toggle() {
        this.toggleableTargets.forEach(target => {
            target.classList.toggle(this.hiddenClass);
        });
    }

    show() {
        this.toggleableTargets.forEach(target => {
            target.classList.remove(this.hiddenClass);
        });
    }

    hide() {
        this.toggleableTargets.forEach(target => {
            target.classList.add(this.hiddenClass);
        });
    }

    // Toggle content (for expandable sections)
    // Click, Enter or Space on the header (role="button", W11). The content starts
    // hidden with `d-none`; the old inline-style check never showed it.
    toggleContent(event) {
        if (event?.type === 'keydown') {
            event.preventDefault();
        }
        if (!this.hasContentTarget) {
            return;
        }
        const content = this.contentTarget;
        const isHidden = content.classList.contains('d-none') || content.style.display === 'none';
        content.classList.toggle('d-none', !isHidden);
        content.style.display = '';
        event?.currentTarget?.setAttribute?.('aria-expanded', isHidden ? 'true' : 'false');

        // Rotate expand icon if present
        if (this.hasExpandIconTarget) {
            this.element.classList.toggle('expanded');
        }
    }

    // Switch tabs. The triggers and the panes may sit in different parts of one card
    // (tabs in the card header, panes in its body), so look in the surrounding card,
    // not only below the controller element. Inactive panes are hidden with d-none.
    switchTab(event) {
        event.preventDefault?.();
        const trigger = event.currentTarget;
        const targetTab = trigger.dataset.tab;
        const scope = this.element.closest('.card') || this.element;

        scope.querySelectorAll('[data-action~="click->toggle#switchTab"]').forEach(button => {
            button.classList.remove('active');
            button.removeAttribute('aria-current');
        });
        trigger.classList.add('active');
        trigger.setAttribute('aria-current', 'true');

        scope.querySelectorAll('[data-tab-content]').forEach(content => {
            const isTarget = content.dataset.tabContent === targetTab;
            content.classList.toggle('active', isTarget);
            content.classList.toggle('d-none', !isTarget);
        });
    }

    // Toggle filter panel
    toggleFilter() {
        if (this.hasFilterPanelTarget) {
            const isHidden = this.filterPanelTarget.style.display === 'none';
            this.filterPanelTarget.style.display = isHidden ? 'block' : 'none';
        }
    }

    // Stop event propagation (for nested interactive elements)
    stopPropagation(event) {
        event.stopPropagation();
    }
}
