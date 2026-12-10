import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['distance', 'airport', 'category', 'output'];
    static values = { url: String };

    connect() {
        this.update();
    }

    disconnect() {
        clearTimeout(this.timer);
        this.abort?.abort();
    }

    update() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.fetchEstimate(), 250);
    }

    async fetchEstimate() {
        const distance = parseFloat(this.distanceTarget.value.replace(',', '.'));

        if (!(distance > 0)) {
            this.outputTarget.textContent = '—';
            return;
        }

        this.abort?.abort();
        this.abort = new AbortController();

        const params = new URLSearchParams({ distanceKm: distance, airport: this.airportTarget.checked ? '1' : '0' });
        if (this.hasCategoryTarget) {
            params.set('category', this.categoryTarget.value);
        }

        try {
            const response = await fetch(`${this.urlValue}?${params}`, {
                headers: { Accept: 'application/json' },
                signal: this.abort.signal,
            });
            const data = await response.json();
            this.outputTarget.textContent = response.ok ? data.price : '—';
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.outputTarget.textContent = '—';
            }
        }
    }
}
