import { Controller } from '@hotwired/stimulus';

const MIN_INTERVAL_MS = 10000;

export default class extends Controller {
    static targets = ['button', 'status'];
    static values = { url: String, token: String };

    disconnect() {
        this.stop();
    }

    toggle() {
        if (this.watchId === undefined) {
            this.start();
        } else {
            this.stop();
            this.statusTarget.textContent = 'Partage arrêté.';
        }
    }

    start() {
        if (!('geolocation' in navigator)) {
            this.statusTarget.textContent = 'Ce navigateur ne permet pas la géolocalisation.';
            return;
        }

        this.lastSentAt = 0;
        this.watchId = navigator.geolocation.watchPosition(
            (position) => this.send(position),
            (error) => {
                this.statusTarget.textContent = error.code === error.PERMISSION_DENIED
                    ? 'Autorisez la localisation pour partager votre position.'
                    : 'Position indisponible pour le moment.';
            },
            { enableHighAccuracy: true, maximumAge: 5000, timeout: 20000 },
        );
        this.buttonTarget.textContent = 'Arrêter le partage';
        this.statusTarget.textContent = 'Recherche de la position…';
    }

    stop() {
        if (this.watchId !== undefined) {
            navigator.geolocation.clearWatch(this.watchId);
            this.watchId = undefined;
        }
        if (this.hasButtonTarget) {
            this.buttonTarget.textContent = 'Partager ma position';
        }
    }

    async send(position) {
        const now = Date.now();
        if (now - this.lastSentAt < MIN_INTERVAL_MS) {
            return;
        }
        this.lastSentAt = now;

        try {
            const response = await fetch(this.urlValue, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': this.tokenValue },
                body: JSON.stringify({
                    latitude: position.coords.latitude,
                    longitude: position.coords.longitude,
                    accuracy: position.coords.accuracy,
                }),
            });

            if (response.status === 409) {
                this.stop();
                this.statusTarget.textContent = 'La course est terminée : partage arrêté.';
                return;
            }
            this.statusTarget.textContent = response.ok
                ? `Position envoyée à ${new Date().toLocaleTimeString('fr-FR')}.`
                : 'La position n\'a pas pu être envoyée.';
        } catch {
            this.statusTarget.textContent = 'Connexion perdue, nouvel essai à la prochaine position.';
        }
    }
}
