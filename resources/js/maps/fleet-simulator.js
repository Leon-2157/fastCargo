import maplibregl from 'maplibre-gl';
import { escapeHtml } from './globe-core.js';
import { createVehicleMarker, setMarkerHeading } from './vehicle-markers.js';

export const MARITIME_CORRIDORS = {
    'IDJKT-MYPKG': [
        [-6.102, 106.885],
        [-5.82, 106.85],
        [-4.85, 106.6],
        [-3.3, 106.1],
        [-2.35, 105.35],
        [-1.45, 105.0],
        [-0.3, 104.75],
        [0.85, 104.45],
        [1.26, 104.25],
        [1.24, 103.75],
        [1.35, 103.4],
        [1.75, 102.8],
        [2.2, 102.15],
        [2.85, 101.25],
        [3.002, 101.398],
    ],
    'MYPKG-IDJKT': [],
};
MARITIME_CORRIDORS['MYPKG-IDJKT'] = [...MARITIME_CORRIDORS['IDJKT-MYPKG']].reverse();

let simSeq = 0;

function haversineKm(p1, p2) {
    const r = 6371;
    const dLat = ((p2[0] - p1[0]) * Math.PI) / 180;
    const dLng = ((p2[1] - p1[1]) * Math.PI) / 180;
    const a =
        Math.sin(dLat / 2) ** 2 +
        Math.cos((p1[0] * Math.PI) / 180) * Math.cos((p2[0] * Math.PI) / 180) * Math.sin(dLng / 2) ** 2;
    return r * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

function buildRouteSegments(points) {
    const distances = [0];
    let totalKm = 0;
    for (let i = 0; i < points.length - 1; i += 1) {
        totalKm += haversineKm(points[i], points[i + 1]);
        distances.push(totalKm);
    }
    return { points, distances, totalKm };
}

function interpolateState(routeData, t) {
    const { points, distances, totalKm } = routeData;
    const clamped = Math.max(0, Math.min(1, t));
    const targetKm = clamped * totalKm;

    let idx = 0;
    for (let i = 0; i < distances.length - 1; i += 1) {
        if (targetKm >= distances[i] && targetKm <= distances[i + 1]) {
            idx = i;
            break;
        }
    }

    const start = points[idx];
    const end = points[idx + 1] || start;
    const span = distances[idx + 1] - distances[idx];
    const ratio = span > 0 ? (targetKm - distances[idx]) / span : 0;

    const lat = start[0] + (end[0] - start[0]) * ratio;
    const lng = start[1] + (end[1] - start[1]) * ratio;

    const dLngRad = ((end[1] - start[1]) * Math.PI) / 180;
    const lat1Rad = (start[0] * Math.PI) / 180;
    const lat2Rad = (end[0] * Math.PI) / 180;
    const y = Math.sin(dLngRad) * Math.cos(lat2Rad);
    const x = Math.cos(lat1Rad) * Math.sin(lat2Rad) - Math.sin(lat1Rad) * Math.cos(lat2Rad) * Math.cos(dLngRad);
    const heading = Math.round(((Math.atan2(y, x) * 180) / Math.PI + 360) % 360);

    const passedLngLat = points.slice(0, idx + 1).map((p) => [p[1], p[0]]);
    passedLngLat.push([lng, lat]);
    const remainingLngLat = [[lng, lat], ...points.slice(idx + 1).map((p) => [p[1], p[0]])];

    return {
        position: [lat, lng],
        lngLat: [lng, lat],
        heading,
        passedLngLat,
        remainingLngLat,
        progressFraction: clamped,
        distanceRemainingNm: (Math.max(0, totalKm - targetKm) * 0.539957).toFixed(1),
    };
}

function formatDms(deg, isLat) {
    const abs = Math.abs(deg);
    const d = Math.floor(abs);
    const minFloat = (abs - d) * 60;
    const m = Math.floor(minFloat);
    const s = Math.floor((minFloat - m) * 60);
    const dir = isLat ? (deg >= 0 ? 'N' : 'S') : (deg >= 0 ? 'E' : 'W');
    return `${d}\u00B0${String(m).padStart(2, '0')}'${String(s).padStart(2, '0')}" ${dir}`;
}

function compassLabel(heading) {
    const sectors = ['N', 'NNE', 'NE', 'ENE', 'E', 'ESE', 'SE', 'SSE', 'S', 'SSW', 'SW', 'WSW', 'W', 'WNW', 'NW', 'NNW'];
    const h = ((Math.round(Number(heading) || 0) % 360) + 360) % 360;
    return `${h}\u00B0 ${sectors[Math.round(h / 22.5) % 16]}`;
}

function lineFeature(coords) {
    return {
        type: 'Feature',
        geometry: { type: 'LineString', coordinates: coords },
        properties: {},
    };
}

export class FastCargoFleetSimulator {
    constructor(map, options = {}) {
        this.map = map;
        this.id = ++simSeq;
        this.origin = options.origin || [-6.102, 106.885];
        this.destination = options.destination || [3.002, 101.398];
        this.originHub = options.originHub || 'IDJKT';
        this.destinationHub = options.destinationHub || 'MYPKG';
        this.vesselName = options.vesselName || 'MV FastCargo Horizon';
        this.voyageNumber = options.voyageNumber || 'FC-VOY-2026';
        this.trackingNumber = options.trackingNumber || 'FC-SEA-IDMY-001';
        this.modality = options.modality || 'SEA';
        this.isSailing = options.isSailing !== false;

        const key = `${this.originHub}-${this.destinationHub}`;
        const rawPoints = MARITIME_CORRIDORS[key]?.length >= 2 ? MARITIME_CORRIDORS[key] : [this.origin, this.destination];
        this.routeData = buildRouteSegments(rawPoints);

        this.passedSourceId = `fc-sim-passed-${this.id}`;
        this.remainingSourceId = `fc-sim-remaining-${this.id}`;
        this.layersReady = false;
        this.vesselMarker = null;
        this.animationFrameId = null;
        this.cycleDurationMs = options.durationMs || 100000;
        this.currentT = 0.35;
        this.baseKnots = this.modality === 'AIR' ? 440 : 17.4;

        this.initLayers();
        if (this.isSailing) {
            this.start();
        }
    }

    initLayers() {
        const initialState = interpolateState(this.routeData, this.currentT);

        const mountGeoJsonLayers = () => {
            if (this.layersReady || !this.map) return;
            if (!this.map.getSource(this.remainingSourceId)) {
                this.map.addSource(this.remainingSourceId, {
                    type: 'geojson',
                    data: lineFeature(initialState.remainingLngLat),
                });
                this.map.addLayer({
                    id: `${this.remainingSourceId}-line`,
                    type: 'line',
                    source: this.remainingSourceId,
                    paint: { 'line-color': '#0284C7', 'line-width': 3, 'line-opacity': 0.55, 'line-dasharray': [3, 4] },
                });
            }
            if (!this.map.getSource(this.passedSourceId)) {
                this.map.addSource(this.passedSourceId, {
                    type: 'geojson',
                    data: lineFeature(initialState.passedLngLat),
                });
                this.map.addLayer({
                    id: `${this.passedSourceId}-line`,
                    type: 'line',
                    source: this.passedSourceId,
                    paint: { 'line-color': '#38BDF8', 'line-width': 4, 'line-opacity': 0.92 },
                });
            }
            this.layersReady = true;
        };

        if (this.map?.isStyleLoaded?.()) {
            mountGeoJsonLayers();
        } else {
            this.map?.once?.('load', mountGeoJsonLayers);
        }

        const makePin = (color, text) => {
            const el = document.createElement('div');
            el.style.cssText = `width:14px;height:14px;border-radius:9999px;background:${color};border:2px solid #F8FAFC;box-shadow:0 0 10px ${color};`;
            return new maplibregl.Marker({ element: el })
                .setPopup(new maplibregl.Popup({ offset: 10 }).setHTML(`<strong>${escapeHtml(text)}</strong>`));
        };

        makePin('#38BDF8', `Origin Port: ${this.originHub}`).setLngLat([this.origin[1], this.origin[0]]).addTo(this.map);
        makePin('#10B981', `Destination Port: ${this.destinationHub}`).setLngLat([this.destination[1], this.destination[0]]).addTo(this.map);

        this.vesselMarker = createVehicleMarker(this.map, initialState.lngLat, this.modality, initialState.heading);
        this.vesselMarker.setPopup(
            new maplibregl.Popup({ offset: 16 }).setHTML(
                `<strong>${escapeHtml(this.vesselName)}</strong><br>` +
                `<span style="font-size:12px;color:#94A3B8;">${escapeHtml(this.voyageNumber)} &bull; ${escapeHtml(this.originHub)} &rarr; ${escapeHtml(this.destinationHub)}</span>`
            )
        );
        this.updateHud(initialState);
    }

    start() {
        if (this.animationFrameId) return;
        let lastTimestamp = performance.now();

        const animate = (timestamp) => {
            const delta = timestamp - lastTimestamp;
            lastTimestamp = timestamp;
            this.currentT += delta / this.cycleDurationMs;
            if (this.currentT > 1.0) this.currentT = 0.05;

            const state = interpolateState(this.routeData, this.currentT);
            if (this.vesselMarker) {
                this.vesselMarker.setLngLat(state.lngLat);
                setMarkerHeading(this.vesselMarker, state.heading);
            }
            if (this.layersReady) {
                this.map.getSource(this.passedSourceId)?.setData(lineFeature(state.passedLngLat));
                this.map.getSource(this.remainingSourceId)?.setData(lineFeature(state.remainingLngLat));
            }
            this.updateHud(state);
            this.animationFrameId = requestAnimationFrame(animate);
        };

        this.animationFrameId = requestAnimationFrame(animate);
    }

    stop() {
        if (this.animationFrameId) {
            cancelAnimationFrame(this.animationFrameId);
            this.animationFrameId = null;
        }
    }

    updateHud(state) {
        const currentKnots = (this.baseKnots + Math.sin(Date.now() / 3000) * 0.4).toFixed(1);
        const pct = `${Math.round(state.progressFraction * 100)}%`;

        const speedEl = document.getElementById('aisHudSpeed');
        const headingEl = document.getElementById('aisHudHeading');
        const coordsEl = document.getElementById('aisHudCoords');
        const progressEl = document.getElementById('aisHudProgress');
        const remainingEl = document.getElementById('aisHudRemaining');
        const progressBar = document.getElementById('aisHudProgressBar');

        if (speedEl) speedEl.textContent = `${currentKnots} kts`;
        if (headingEl) headingEl.textContent = compassLabel(state.heading);
        if (coordsEl) coordsEl.textContent = `${formatDms(state.position[0], true)}, ${formatDms(state.position[1], false)}`;
        if (progressEl) progressEl.textContent = pct;
        if (remainingEl) remainingEl.textContent = `${state.distanceRemainingNm} NM remaining`;
        if (progressBar) progressBar.style.width = pct;
    }
}

FastCargoFleetSimulator.MARITIME_CORRIDORS = MARITIME_CORRIDORS;
if (typeof window !== 'undefined') {
    window.FastCargoFleetSimulator = FastCargoFleetSimulator;
    window.FastCargoMaritimeCruise = FastCargoFleetSimulator;
}
