import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['distance', 'airport', 'category', 'pickupAt', 'code', 'stop', 'output', 'detail'];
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
        if (this.hasPickupAtTarget && this.pickupAtTarget.value !== '') {
            params.set('pickupAt', this.pickupAtTarget.value);
        }
        const stops = this.stopTargets.filter((input) => input.value.trim() !== '').length;
        if (stops > 0) {
            params.set('stops', String(stops));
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
                return;
            }

            const details = [];
            if (data.stops > 0) {
                details.push(`${data.stops} arrêt${data.stops > 1 ? 's' : ''} inclus`);
            }
            if (data.surcharge) {
                details.push(data.surcharge.label);
            }
            if (data.promoCode) {
                details.push(`code ${data.promoCode} : −${data.discount}, au lieu de ${data.listPrice}`);
            } else if (data.promoError) {
                details.push(data.promoError);
            }
            this.show(data.price, details.join(' · '));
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
