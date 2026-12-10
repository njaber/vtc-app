import { Controller } from '@hotwired/stimulus';
import L from 'leaflet';
import 'leaflet/dist/leaflet.min.css';

/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['map', 'position'];

    connect() {
        if (!this.mapTarget.leafletMap) {
            this.mapTarget.leafletMap = L.map(this.mapTarget, { zoomControl: true }).setView([48.8566, 2.3522], 11);
            L.tileLayer(
                'https://data.geopf.fr/wmts?SERVICE=WMTS&REQUEST=GetTile&VERSION=1.0.0&LAYER=GEOGRAPHICALGRIDSYSTEMS.PLANIGNV2&STYLE=normal&TILEMATRIXSET=PM&FORMAT=image/png&TILEMATRIX={z}&TILEROW={y}&TILECOL={x}',
                { maxZoom: 19, attribution: '© <a href="https://www.ign.fr/">IGN</a> – Géoplateforme' },
            ).addTo(this.mapTarget.leafletMap);
        }
        this.map = this.mapTarget.leafletMap;
        this.map.invalidateSize();
        this.show();
    }

    positionTargetConnected() {
        this.show();
    }

    show() {
        if (!this.map || !this.hasPositionTarget) {
            return;
        }

        const { latitude, longitude, accuracy } = this.positionTarget.dataset;
        if (latitude === undefined || longitude === undefined) {
            return;
        }

        const point = [parseFloat(latitude), parseFloat(longitude)];
        const radius = parseFloat(accuracy) || 0;

        if (!this.mapTarget.carMarker) {
            this.mapTarget.carMarker = L.circleMarker(point, { radius: 9, color: '#111827', weight: 3, fillColor: '#facc15', fillOpacity: 1 }).addTo(this.map);
            this.mapTarget.accuracyCircle = L.circle(point, { radius, color: '#facc15', weight: 1, fillOpacity: 0.15 }).addTo(this.map);
            this.map.setView(point, 15);
        } else {
            this.mapTarget.carMarker.setLatLng(point);
            this.mapTarget.accuracyCircle.setLatLng(point).setRadius(radius);
            if (!this.map.getBounds().pad(-0.2).contains(point)) {
                this.map.panTo(point);
            }
        }
    }
}
