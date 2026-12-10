import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['distance', 'airport', 'category', 'code', 'output', 'detail'];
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
            this.show('—', '');
            return;
        }

        this.abort?.abort();
        this.abort = new AbortController();

        const params = new URLSearchParams({ distanceKm: distance, airport: this.airportTarget.checked ? '1' : '0' });
        if (this.hasCategoryTarget) {
            params.set('category', this.categoryTarget.value);
        }
        if (this.hasCodeTarget && this.codeTarget.value.trim() !== '') {
            params.set('code', this.codeTarget.value.trim());
        }

        try {
            const response = await fetch(`${this.urlValue}?${params}`, {
                headers: { Accept: 'application/json' },
                signal: this.abort.signal,
            });
            const data = await response.json();
            if (!response.ok) {
                this.show('—', '');
            } else if (data.promoCode) {
                this.show(data.price, `au lieu de ${data.listPrice} (code ${data.promoCode} : −${data.discount})`);
            } else {
                this.show(data.price, data.promoError ?? '');
            }
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.show('—', '');
            }
        }
    }

    show(price, detail) {
        this.outputTarget.textContent = price;
        if (this.hasDetailTarget) {
            this.detailTarget.textContent = detail;
        }
    }
}
