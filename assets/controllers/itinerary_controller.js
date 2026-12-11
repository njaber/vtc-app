import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['pickup', 'dropoff', 'stop', 'distance', 'airport', 'status'];
    static values = { addressesUrl: String, itineraryUrl: String };

    disconnect() {
        clearTimeout(this.suggestTimer);
        this.suggestAbort?.abort();
        this.routeAbort?.abort();
    }

    suggest(event) {
        const input = event.target;
        clearTimeout(this.suggestTimer);

        if (input.value.trim().length < 3) {
            return;
        }

        this.suggestTimer = setTimeout(() => this.fetchSuggestions(input), 250);
    }

    async fetchSuggestions(input) {
        this.suggestAbort?.abort();
        this.suggestAbort = new AbortController();

        try {
            const response = await fetch(`${this.addressesUrlValue}?${new URLSearchParams({ q: input.value })}`, {
                headers: { Accept: 'application/json' },
                signal: this.suggestAbort.signal,
            });
            if (!response.ok) {
                return;
            }

            const options = (await response.json()).map(({ label }) => {
                const option = document.createElement('option');
                option.value = label;
                return option;
            });
            input.list?.replaceChildren(...options);
        } catch (error) {
            if (error.name !== 'AbortError') {
                input.list?.replaceChildren();
            }
        }
    }

    async compute() {
        const from = this.pickupTarget.value.trim();
        const to = this.dropoffTarget.value.trim();

        if (from === '' || to === '') {
            return;
        }

        this.routeAbort?.abort();
        this.routeAbort = new AbortController();
        this.status('Calcul de l’itinéraire…');

        try {
            const params = new URLSearchParams({ depart: from, arrivee: to });
            this.stopTargets
                .map((input) => input.value.trim())
                .filter((stop) => stop !== '')
                .forEach((stop) => params.append('etapes[]', stop));

            const response = await fetch(`${this.itineraryUrlValue}?${params}`, {
                headers: { Accept: 'application/json' },
                signal: this.routeAbort.signal,
            });
            const data = await response.json();

            if (!response.ok) {
                this.status(data.error ?? 'Itinéraire indisponible : saisissez la distance.', true);
                return;
            }

            this.distanceTarget.value = data.distanceKm;
            this.distanceTarget.dispatchEvent(new Event('input', { bubbles: true }));

            if (data.toAirport && this.hasAirportTarget && !this.airportTarget.checked) {
                this.airportTarget.checked = true;
                this.airportTarget.dispatchEvent(new Event('change', { bubbles: true }));
            }

            const distance = data.distanceKm.toLocaleString('fr-FR');
            const stops = data.stops.length > 0 ? ` · ${data.stops.length} arrêt${data.stops.length > 1 ? 's' : ''}` : '';
            this.status(`Itinéraire : ${distance} km, environ ${data.durationMinutes} min${stops}${data.toAirport ? ' · aéroport détecté' : ''}.`);
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.status('Itinéraire indisponible : saisissez la distance.', true);
            }
        }
    }

    status(message, isError = false) {
        if (!this.hasStatusTarget) {
            return;
        }

        this.statusTarget.textContent = message;
        this.statusTarget.classList.toggle('itinerary--error', isError);
    }
}
