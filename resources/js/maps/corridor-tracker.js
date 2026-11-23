import maplibregl from 'maplibre-gl';
import { createGlobeMap, escapeHtml } from './globe-core.js';
import { createVehicleMarker, normalizeMode, smoothMoveMarker } from './vehicle-markers.js';
import { connectFleetSocket, ensureCornerStatusBadge } from './telemetry-socket.js';
import { createTrailGeoJson, mountTrailLayers, renderFocusHubDots, startRouteAnimator, updateTrailLayers } from './route-animator.js';

const CORRIDOR_SOURCE = 'fc-live-corridor-src';
const TERMINAL_STATUSES = new Set(['DELIVERED', 'CANCELLED', 'FAILED']);

function formatDms(deg, isLat) {
    const abs = Math.abs(deg);
    const d = Math.floor(abs);
    const minFloat = (abs - d) * 60;
    const m = Math.floor(minFloat);
    const s = Math.floor((minFloat - m) * 60);
    return `${d}\u00B0${String(m).padStart(2, '0')}'${String(s).padStart(2, '0')}" ${isLat ? (deg >= 0 ? 'N' : 'S') : (deg >= 0 ? 'E' : 'W')}`;
}

function compassLabel(heading) {
    const sectors = ['N', 'NNE', 'NE', 'ENE', 'E', 'ESE', 'SE', 'SSE', 'S', 'SSW', 'SW', 'WSW', 'W', 'WNW', 'NW', 'NNW'];
    const h = ((Math.round(Number(heading) || 0) % 360) + 360) % 360;
    return `${h}\u00B0 ${sectors[Math.round(h / 22.5) % 16]}`;
}

const toLngLat = (latLng) => [Number(latLng[1]), Number(latLng[0])];

function resolveSegments(options, origin, currentPos, destination) {
    if (Array.isArray(options.routeGeometry?.segments) && options.routeGeometry.segments.length > 0) {
        return options.routeGeometry.segments;
    }
    if (Array.isArray(options.legSegments) && options.legSegments.length > 0) {
        return options.legSegments.filter((s) => Array.isArray(s?.from) && Array.isArray(s?.to)).map((s, idx) => ({
            sequence_order: idx + 1, transport_mode: normalizeMode(s.mode), status: 'PENDING', coordinates: [toLngLat(s.from), toLngLat(s.to)],
        }));
    }
    return [{ sequence_order: 1, transport_mode: 'SEA', status: 'IN_TRANSIT', coordinates: [toLngLat(origin), toLngLat(currentPos), toLngLat(destination)] }];
}

export function initLiveCorridorMap(options = {}) {
    const mapId = options.mapElementId || 'shipmentMap';
    const el = document.getElementById(mapId);
    if (!el) return null;

    const origin = options.origin || [-6.105, 106.8847];
    const destination = options.destination || [1.2654, 103.8198];
    const currentPos = options.currentPos || origin;
    const maskLocalCoords = Boolean(options.maskLocalCoords);
    const bookingId = String(options.bookingId || '');
    const segments = resolveSegments(options, origin, currentPos, destination);
    const hubs = Array.isArray(options.routeGeometry?.hubs) ? options.routeGeometry.hubs : [];

    const map = createGlobeMap(el, {
        center: [(Number(origin[1]) + Number(destination[1])) / 2, (Number(origin[0]) + Number(destination[0])) / 2],
        zoom: 5,
        pitch: 22,
        scrollZoom: options.scrollWheelZoom !== false,
    });

    const fullBounds = new maplibregl.LngLatBounds();
    segments.forEach((s) => (s.coordinates || []).forEach((c) => fullBounds.extend(c)));

    const activeSeg = segments.find((s) => ['IN_TRANSIT', 'ARRIVED_HUB'].includes(String(s.status || '').toUpperCase()));
    const activeIdx = activeSeg ? segments.indexOf(activeSeg) : -1;
    const activeBounds = new maplibregl.LngLatBounds();
    (activeSeg?.coordinates || []).forEach((c) => activeBounds.extend(c));

    const fitInitialBounds = (preferFull = false) => {
        const b = !preferFull && !activeBounds.isEmpty() ? activeBounds : fullBounds;
        if (!b.isEmpty()) map.fitBounds(b, { padding: 48, maxZoom: 10, duration: 550 });
    };

    let trailReady = false;
    map.on('load', () => {
        mountTrailLayers(map, CORRIDOR_SOURCE);
        trailReady = true;
        updateTrailLayers(map, CORRIDOR_SOURCE, createTrailGeoJson(segments, activeIdx, activeSeg?.status === 'ARRIVED_HUB' ? 1 : 0));
        fitInitialBounds(false);
    });

    const addHubMarker = (latLng, color, label) => {
        const dot = document.createElement('div');
        dot.style.cssText = `width:12px;height:12px;border-radius:9999px;background:${color};border:2px solid #F8FAFC;box-shadow:0 0 8px ${color};`;
        return new maplibregl.Marker({ element: dot }).setLngLat(toLngLat(latLng)).setPopup(new maplibregl.Popup({ offset: 10 }).setHTML(`<div>${escapeHtml(label)}</div>`)).addTo(map);
    };

    renderFocusHubDots(map, hubs, []);
    addHubMarker(origin, '#10B981', options.originLabel || 'Origin Hub');
    addHubMarker(destination, '#F43F5E', options.destinationLabel || 'Destination Hub');

    let vehicleMarker = null;
    let currentMode = null;
    let lockFollow = false;

    const lockBtn = document.querySelector(`[data-corridor-lock-follow="${mapId}"]`);
    const fitBtn = document.querySelector(`[data-corridor-fit-route="${mapId}"]`);
    lockBtn?.addEventListener('click', () => {
        lockFollow = !lockFollow;
        lockBtn.classList.toggle('is-active', lockFollow);
        lockBtn.setAttribute('aria-pressed', String(lockFollow));
        const pos = vehicleMarker?.getLngLat?.();
        if (lockFollow && pos) map.easeTo({ center: [pos.lng, pos.lat], zoom: Math.max(map.getZoom(), 7), duration: 400 });
    });
    fitBtn?.addEventListener('click', () => {
        lockFollow = false;
        lockBtn?.classList.remove('is-active');
        lockBtn?.setAttribute('aria-pressed', 'false');
        fitInitialBounds(true);
    });

    const resolveMaskedLatLng = (frame) => {
        if (maskLocalCoords) {
            const legType = String(frame.leg_type || '').toUpperCase();
            if (legType === 'FIRST_MILE') return [Number(origin[0]), Number(origin[1])];
            if (legType === 'LAST_MILE') return [Number(destination[0]), Number(destination[1])];
        }
        return [Number(frame.latitude), Number(frame.longitude)];
    };

    const updateHud = (frame, overridePos = null, overrideFrac = null) => {
        const hudEl = document.getElementById('liveTelemetryHud');
        if (hudEl) hudEl.classList.remove('d-none');
        const mode = normalizeMode(frame.transport_mode);
        const speed = Number(frame.speed_knots || (mode === 'AIR' ? 420 : mode === 'TRUCK' ? 42 : 18.5));
        const [lat, lng] = overridePos ? [overridePos[1], overridePos[0]] : resolveMaskedLatLng(frame);

        const setTxt = (id, v) => { const node = document.getElementById(id); if (node) node.textContent = v; };
        setTxt('aisHudTitle', mode === 'TRUCK' ? 'Road GPS Telemetry' : mode === 'AIR' ? 'Air Cargo Telemetry' : 'Maritime AIS Telemetry');
        setTxt('aisHudSpeed', `${speed.toFixed(1)}${mode === 'TRUCK' ? ' km/h' : ' kts'}`);
        setTxt('aisHudHeading', compassLabel(frame.heading_degrees || 0));
        if (Number.isFinite(lat) && Number.isFinite(lng)) setTxt('aisHudCoords', `${formatDms(lat, true)}, ${formatDms(lng, false)}`);

        const step = Number(frame.step || 0);
        const total = Math.max(1, Number(frame.total_steps || 1));
        const pct = overrideFrac !== null ? Math.min(100, Math.round(overrideFrac * 100)) : (step > 0 ? Math.min(100, Math.round((step / total) * 100)) : frame.status === 'ARRIVED_HUB' ? 100 : 25);
        const bar = document.getElementById('aisHudProgressBar');
        if (bar) bar.style.width = `${pct}%`;
        setTxt('aisHudProgress', `${pct}% Completed`);
        setTxt('aisHudRemaining', step > 0 ? `Step ${step}/${total} (${frame.corridor || ''})` : frame.corridor || 'Live Transit');
    };

    let lastFrame = null;
    const animator = startRouteAnimator({
        map,
        sourceId: CORRIDOR_SOURCE,
        segments,
        getMarker: () => vehicleMarker,
        getLockFollow: () => lockFollow,
        onFrame: (sample) => {
            if (lastFrame && trailReady) updateHud({ ...lastFrame, heading_degrees: sample.heading }, sample.lngLat, sample.fraction);
        },
    });

    const applyTelemetryFrame = (frame) => {
        if (!frame || !Number.isFinite(Number(frame.latitude)) || !Number.isFinite(Number(frame.longitude))) return;
        lastFrame = frame;
        const mode = normalizeMode(frame.transport_mode);
        const heading = Number(frame.heading_degrees || 0);
        const [lat, lng] = resolveMaskedLatLng(frame);
        const lngLat = [lng, lat];

        if (!vehicleMarker || currentMode !== mode) {
            vehicleMarker?.remove();
            currentMode = mode;
            vehicleMarker = createVehicleMarker(map, lngLat, mode, heading);
        } else if (!frame.geometry) {
            smoothMoveMarker(vehicleMarker, lngLat, heading, 850);
        }

        vehicleMarker.setPopup(new maplibregl.Popup({ offset: 14 }).setHTML(
            `<strong>${escapeHtml(frame.carrier_name || `FastCargo ${mode}`)}</strong><br>${escapeHtml(frame.corridor || '')}<br>Mode: ${escapeHtml(mode)} &bull; ${escapeHtml(frame.status || 'IN_TRANSIT')}`
        ));
        if (!maskLocalCoords || !['FIRST_MILE', 'LAST_MILE'].includes(String(frame.leg_type || '').toUpperCase())) {
            animator.syncFrame(frame);
        }
        updateHud(frame);
    };

    const updateStatusBadges = (snapshot) => {
        if (!snapshot) return;
        const badgeEl = document.getElementById('liveBookingStatusBadge');
        if (badgeEl && snapshot.cargo_status) badgeEl.textContent = String(snapshot.cargo_status).replace(/_/g, ' ');
        (snapshot.legs || []).forEach((leg) => {
            const legBadge = document.querySelector(`[data-leg-status-id="${leg.id}"]`);
            if (!legBadge) return;
            legBadge.textContent = leg.status;
            legBadge.className = `fc-badge ${leg.status === 'COMPLETED' ? 'fc-badge-emerald' : leg.status === 'IN_TRANSIT' ? 'fc-badge-cyan' : leg.status === 'ARRIVED_HUB' ? 'fc-badge-amber' : 'fc-badge-slate'}`;
        });
    };

    if (options.initialSnapshot?.live) applyTelemetryFrame(options.initialSnapshot.live);
    else if (options.defaultMovingMode) applyTelemetryFrame({ transport_mode: options.defaultMovingMode, latitude: currentPos[0], longitude: currentPos[1], heading_degrees: 0, status: options.bookingStatus || 'IN_TRANSIT', carrier_name: `FastCargo ${options.defaultMovingMode}`, corridor: `${options.originCode || 'Origin'} -> ${options.destCode || 'Dest'}` });
    else addHubMarker(currentPos, '#F43F5E', `Current Station: ${options.bookingStatus || 'BOOKED'}`);

    let isTerminalStatus = TERMINAL_STATUSES.has(String(options.bookingStatus || ''));
    let stopSocket = () => {};
    const pollLiveSnapshot = async () => {
        if (isTerminalStatus || !options.pollUrl || document.visibilityState === 'hidden') return null;
        try {
            const resp = await fetch(options.pollUrl, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (!resp.ok) return null;
            const snapshot = await resp.json();
            updateStatusBadges(snapshot);
            if (snapshot?.live) applyTelemetryFrame(snapshot.live);
            if (snapshot && TERMINAL_STATUSES.has(String(snapshot.cargo_status || ''))) { isTerminalStatus = true; stopSocket?.(); animator.stop(); }
            return snapshot;
        } catch { return null; }
    };

    stopSocket = connectFleetSocket({
        pusherKey: options.pusherKey,
        pusherHost: options.pusherHost,
        pusherPort: options.pusherPort,
        statusBadgeEl: ensureCornerStatusBadge(el.parentElement),
        pollFn: !isTerminalStatus && options.pollUrl ? () => (document.visibilityState !== 'hidden' ? pollLiveSnapshot() : null) : null,
        pollIntervalMs: 1500,
        onEvent(data) {
            if (bookingId && String(data?.cargo_booking_id || '') !== bookingId) return;
            applyTelemetryFrame(data);
        },
    });

    return map;
}

if (typeof window !== 'undefined') window.FastCargoLiveCorridorMap = { init: initLiveCorridorMap };
