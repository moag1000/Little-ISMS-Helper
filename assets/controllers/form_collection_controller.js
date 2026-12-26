import { Controller } from '@hotwired/stimulus';

/**
 * Add and remove rows of a Symfony collection field (put the controller on the widget itself). The widget carries the row template in
 * data-prototype ("__name__" stands for the row number); the buttons are created here so the
 * markup stays the form theme's own.
 */
export default class extends Controller {
    static values = { addLabel: String, removeLabel: String };

    connect() {
        this.list = this.element.hasAttribute('data-prototype') ? this.element : this.element.querySelector('[data-prototype]');
        if (!this.list) {
            return;
        }
        this.next = Array.from(this.list.children).length;
        Array.from(this.list.children).forEach((row) => this.addRemoveButton(row));

        const add = document.createElement('button');
        add.type = 'button';
        add.className = 'fa-cyber-btn fa-cyber-btn--sm fa-cyber-btn--ghost mt-2';
        add.textContent = this.addLabelValue;
        add.addEventListener('click', () => this.add());
        this.list.after(add);
    }

    add() {
        const html = this.list.dataset.prototype.replace(/__name__/g, String(this.next));
        this.next += 1;
        const holder = document.createElement('div');
        holder.innerHTML = html.trim();
        const row = holder.firstElementChild;
        this.list.append(row);
        this.addRemoveButton(row);
    }

    addRemoveButton(row) {
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'fa-cyber-btn fa-cyber-btn--sm fa-cyber-btn--ghost mb-3';
        remove.textContent = this.removeLabelValue;
        remove.addEventListener('click', () => row.remove());
        row.append(remove);
    }
}
