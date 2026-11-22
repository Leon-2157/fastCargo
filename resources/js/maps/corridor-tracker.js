import maplibregl from 'maplibre-gl';
import { createGlobeMap, escapeHtml } from './globe-core.js';
import { createVehicleMarker, normalizeMode, smoothMoveMarker } from './vehicle-markers.js';
import { connectFleetSocket, ensureCornerStatusBadge } from './telemetry-socket.js';

const CORRIDOR_SOURCE = 'fc-live-corridor-src';
const TERMINAL_STATUSES = new Set(['DELIVERED', 'CANCELLED', 'FAILED']);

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

function toLngLat(latLng) {
    return [Number(latLng[1]), Number(latLng[0])];
}

function buildCorridorGeoJson(legSegments, origin, currentPos, destination) {
    if (legSegments.length > 0) {
        return {
            type: 'FeatureCollection',
            features: legSegments
                .filter((seg) => Array.isArray(seg?.from) && Array.isArray(seg?.to))
                .map((seg) => ({
                    type: 'Feature',
                    properties: {
                        mode: normalizeMode(seg.mode),
                        label: seg.label || `${normalizeMode(seg.mode)} Corridor`,
                    },
                    geometry: {
                        type: 'LineString',
                        coordinates: [toLngLat(seg.from), toLngLat(seg.to)],
                    },
                })),
        };
    }

    return {
        type: 'FeatureCollection',
        features: [{
            type: 'Feature',
            properties: { mode: 'SEA', label: 'Regional Corridor' },
            geometry: {
                type: 'LineString',
                coordinates: [toLngLat(origin), toLngLat(currentPos), toLngLat(destination)],
            },
        }],
    };
}

export function initLiveCorridorMap(options = {}) {
    const el = document.getElementById(options.mapElementId || 'shipmentMap');
    if (!el) {
        return null;
    }

    const origin = options.origin || [-6.105, 106.8847];
    const destination = options.destination || [1.2654, 103.8198];
    const currentPos = options.currentPos || origin;
    const legSegments = Array.isArray(options.legSegments) ? options.legSegments : [];
    const maskLocalCoords = Boolean(options.maskLocalCoords);
    const bookingId = String(options.bookingId || '');

    const centerLngLat = [
        (Number(origin[1]) + Number(destination[1])) / 2,
        (Number(origin[0]) + Number(destination[0])) / 2,
    ];

    const map = createGlobeMap(el, {
        center: centerLngLat,
        zoom: 5,
        pitch: 22,
        scrollZoom: options.scrollWheelZoom !== false,
    });

    const corridorData = buildCorridorGeoJson(legSegments, origin, currentPos, destination);
    const bounds = new maplibregl.LngLatBounds();
    corridorData.features.forEach((f) => f.geometry.coordinates.forEach((c) => bounds.extend(c)));

    map.on('load', () => {
        map.addSource(CORRIDOR_SOURCE, { type: 'geojson', data: corridorData });

        map.addLayer({
            id: 'fc-corridor-sea',
            type: 'line',
            source: CORRIDOR_SOURCE,
            filter: ['==', ['get', 'mode'], 'SEA'],
            paint: { 'line-color': '#38BDF8', 'line-width': 3.5, 'line-opacity': 0.88 },
        });
        map.addLayer({
            id: 'fc-corridor-air',
            type: 'line',
            source: CORRIDOR_SOURCE,
            filter: ['==', ['get', 'mode'], 'AIR'],
            paint: { 'line-color': '#818CF8', 'line-width': 3.5, 'line-opacity': 0.88, 'line-dasharray': [2, 3] },
        });
        map.addLayer({
            id: 'fc-corridor-truck',
            type: 'line',
            source: CORRIDOR_SOURCE,
            filter: ['==', ['get', 'mode'], 'TRUCK'],
            paint: { 'line-color': '#F59E0B', 'line-width': 3.5, 'line-opacity': 0.88, 'line-dasharray': [4, 3] },
        });

        if (!bounds.isEmpty()) {
            map.fitBounds(bounds, { padding: 48, maxZoom: 10, duration: 600 });
        }
    });

    const addHubMarker = (latLng, color, label) => {
        const dot = document.createElement('div');
        dot.style.cssText = `width:12px;height:12px;border-radius:9999px;background:${color};border:2px solid #F8FAFC;box-shadow:0 0 8px ${color};`;
        return new maplibregl.Marker({ element: dot })
            .setLngLat(toLngLat(latLng))
            .setPopup(new maplibregl.Popup({ offset: 10 }).setHTML(`<div>${escapeHtml(label)}</div>`))
            .addTo(map);
    };

    addHubMarker(origin, '#10B981', options.originLabel || 'Origin Hub');
    addHubMarker(destination, '#F43F5E', options.destinationLabel || 'Destination Hub');

    let vehicleMarker = null;
    let currentMode = null;

    const resolveMaskedLatLng = (frame) => {
        if (maskLocalCoords) {
            const legType = String(frame.leg_type || '').toUpperCase();
            if (legType === 'FIRST_MILE') return [Number(origin[0]), Number(origin[1])];
            if (legType === 'LAST_MILE') return [Number(destination[0]), Number(destination[1])];
        }
        return [Number(frame.latitude), Number(frame.longitude)];
    };

    const updateHud = (frame) => {
        const hudEl = document.getElementById('liveTelemetryHud');
        if (hudEl) hudEl.classList.remove('d-none');

        const mode = normalizeMode(frame.transport_mode);
        const unit = mode === 'TRUCK' ? ' km/h' : ' kts';
        const speed = Number(frame.speed_knots || (mode === 'AIR' ? 420 : mode === 'TRUCK' ? 42 : 18.5));
        const [lat, lng] = resolveMaskedLatLng(frame);

        const titleEl = document.getElementById('aisHudTitle');
        const speedEl = document.getElementById('aisHudSpeed');
        const headingEl = document.getElementById('aisHudHeading');
        const coordsEl = document.getElementById('aisHudCoords');
        const progressEl = document.getElementById('aisHudProgress');
        const remainingEl = document.getElementById('aisHudRemaining');
        const progressBar = document.getElementById('aisHudProgressBar');

        if (titleEl) {
            titleEl.textContent = mode === 'TRUCK' ? 'Road GPS Telemetry' : mode === 'AIR' ? 'Air Cargo Telemetry' : 'Maritime AIS Telemetry';
        }
        if (speedEl) speedEl.textContent = `${speed.toFixed(1)}${unit}`;
        if (headingEl) headingEl.textContent = compassLabel(frame.heading_degrees || 0);
        if (coordsEl && Number.isFinite(lat) && Number.isFinite(lng)) {
            coordsEl.textContent = `${formatDms(lat, true)}, ${formatDms(lng, false)}`;
        }

        const step = Number(frame.step || 0);
        const total = Math.max(1, Number(frame.total_steps || 1));
        const pct = step > 0 ? Math.min(100, Math.round((step / total) * 100)) : frame.status === 'ARRIVED_HUB' ? 100 : 25;

        if (progressBar) progressBar.style.width = `${pct}%`;
        if (progressEl) progressEl.textContent = `${pct}% Completed`;
        if (remainingEl) {
            remainingEl.textContent = step > 0 ? `Step ${step}/${total} (${frame.corridor || ''})` : frame.corridor || 'Live Transit';
        }
    };

    const applyTelemetryFrame = (frame) => {
        if (!frame || !Number.isFinite(Number(frame.latitude)) || !Number.isFinite(Number(frame.longitude))) {
            return;
        }
        const mode = normalizeMode(frame.transport_mode);
        const heading = Number(frame.heading_degrees || 0);
        const [lat, lng] = resolveMaskedLatLng(frame);
        const lngLat = [lng, lat];

        if (!vehicleMarker || currentMode !== mode) {
            vehicleMarker?.remove();
            currentMode = mode;
            vehicleMarker = createVehicleMarker(map, lngLat, mode, heading);
        } else {
            smoothMoveMarker(vehicleMarker, lngLat, heading, 850);
        }

        const popupHtml = `<strong>${escapeHtml(frame.carrier_name || `FastCargo ${mode}`)}</strong><br>` +
            `${escapeHtml(frame.corridor || '')}<br>Mode: ${escapeHtml(mode)} &bull; ${escapeHtml(frame.status || 'IN_TRANSIT')}`;
        vehicleMarker.setPopup(new maplibregl.Popup({ offset: 14 }).setHTML(popupHtml));
        updateHud(frame);
    };

    const updateStatusBadges = (snapshot) => {
        if (!snapshot) return;
        const badgeEl = document.getElementById('liveBookingStatusBadge');
        if (badgeEl && snapshot.cargo_status) {
            badgeEl.textContent = String(snapshot.cargo_status).replace(/_/g, ' ');
        }
        if (Array.isArray(snapshot.legs)) {
            snapshot.legs.forEach((leg) => {
                const legBadge = document.querySelector(`[data-leg-status-id="${leg.id}"]`);
                if (!legBadge) return;
                legBadge.textContent = leg.status;
                legBadge.className = `fc-badge ${
                    leg.status === 'COMPLETED' ? 'fc-badge-emerald' : leg.status === 'IN_TRANSIT' ? 'fc-badge-cyan' : leg.status === 'ARRIVED_HUB' ? 'fc-badge-amber' : 'fc-badge-slate'
                }`;
            });
        }
    };

    if (options.initialSnapshot?.live) {
        applyTelemetryFrame(options.initialSnapshot.live);
    } else if (options.defaultMovingMode) {
        applyTelemetryFrame({
            transport_mode: options.defaultMovingMode,
            latitude: currentPos[0],
            longitude: currentPos[1],
            heading_degrees: 0,
            status: options.bookingStatus || 'IN_TRANSIT',
            carrier_name: `FastCargo ${options.defaultMovingMode}`,
            corridor: `${options.originCode || 'Origin'} -> ${options.destCode || 'Dest'}`,
        });
    } else {
        addHubMarker(currentPos, '#F43F5E', `Current Station: ${options.bookingStatus || 'BOOKED'}`);
    }

    let isTerminalStatus = TERMINAL_STATUSES.has(String(options.bookingStatus || ''));
    const badgeEl = ensureCornerStatusBadge(el.parentElement);
    let stopSocket = () => {};

    const pollLiveSnapshot = async () => {
        if (isTerminalStatus || !options.pollUrl || (typeof document !== 'undefined' && document.visibilityState === 'hidden')) return null;
        try {
            const resp = await fetch(options.pollUrl, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!resp.ok) return null;
            const snapshot = await resp.json();
            updateStatusBadges(snapshot);
            if (snapshot?.live) applyTelemetryFrame(snapshot.live);
            if (snapshot && TERMINAL_STATUSES.has(String(snapshot.cargo_status || ''))) {
                isTerminalStatus = true;
                stopSocket?.();
            }
            return snapshot;
        } catch {
            return null;
        }
    };

    stopSocket = connectFleetSocket({
        pusherKey: options.pusherKey,
        pusherHost: options.pusherHost,
        pusherPort: options.pusherPort,
        statusBadgeEl: badgeEl,
        pollFn: !isTerminalStatus && options.pollUrl
            ? () => (typeof document === 'undefined' || document.visibilityState !== 'hidden' ? pollLiveSnapshot() : null)
            : null,
        pollIntervalMs: 1500,
        onEvent(data) {
            if (bookingId && String(data?.cargo_booking_id || '') !== bookingId) return;
            applyTelemetryFrame(data);
        },
    });

    return map;
}

if (typeof window !== 'undefined') {
    window.FastCargoLiveCorridorMap = {
        init: initLiveCorridorMap,
    };
}
