import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['list', 'addButton'];
    static values = { prototype: String, index: Number, max: Number };

    connect() {
        this.toggleButton();
    }

    add() {
        if (this.listTarget.children.length >= this.maxValue) {
            return;
        }

        const row = document.createElement('div');
        row.className = 'stop-row';
        row.innerHTML = this.prototypeValue.replace(/__name__/g, String(this.indexValue++));
        row.append(this.removeButton());
        this.listTarget.append(row);
        row.querySelector('input')?.focus();
        this.toggleButton();
    }

    remove(event) {
        event.target.closest('.stop-row')?.remove();
        this.toggleButton();
        this.dispatch('changed');
    }

    removeButton() {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn--small btn--ghost';
        button.textContent = 'Retirer';
        button.dataset.action = 'stops#remove';

        return button;
    }

    toggleButton() {
        if (this.hasAddButtonTarget) {
            this.addButtonTarget.hidden = this.listTarget.children.length >= this.maxValue;
        }
    }
}
