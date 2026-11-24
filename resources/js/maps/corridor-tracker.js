import maplibregl from 'maplibre-gl';
import { createFlatMap, escapeHtml, setMapResetAction } from './globe-core.js';
import { attachSonarPing, createVehicleMarker, normalizeMode, smoothMoveMarker } from './vehicle-markers.js';
import { bindVehiclePopup } from './vehicle-popup.js';
import { connectFleetSocket } from './telemetry-socket.js';
import { applyFocusTrail, createTrailGeoJson, mountTrailLayers, startRouteAnimator, updateTrailLayers } from './route-animator.js';

const sourceId = 'fc-live-corridor-src';
const terminal = new Set(['DELIVERED', 'CANCELLED', 'FAILED']);
const toLngLat = ([lat, lng]) => [Number(lng), Number(lat)];

function pin(map, point, title, address, end = false) {
    const dot = document.createElement('button');
    dot.type = 'button';
    dot.className = 'fc-corridor-pin';
    dot.style.setProperty('--pin-color', end ? '#f43f5e' : '#10b981');
    dot.setAttribute('aria-label', title);
    const marker = new maplibregl.Marker({ element: dot }).setLngLat(point)
        .setPopup(new maplibregl.Popup({ offset: 12 }).setHTML('<strong>' + escapeHtml(title) + '</strong>' +
            (address && address !== title ? '<p>' + escapeHtml(address) + '</p>' : ''))).addTo(map);
    return marker;
}

function historySegments(segments, status) {
    if (status === 'DELIVERED') return segments.map((segment) => ({ ...segment, status: 'COMPLETED' }));
    const stopIndex = segments.findIndex((segment) => ['FAILED', 'CANCELLED', 'IN_TRANSIT', 'ARRIVED_HUB'].includes(segment.status));
    return (stopIndex >= 0 ? segments.slice(0, stopIndex + 1) : segments.filter(({ status: state }) => state === 'COMPLETED'))
        .map((segment) => ({ ...segment, status: 'PENDING', color: status === 'FAILED' ? '#fb7185' : '#94a3b8' }));
}

export function initLiveCorridorMap(options = {}) {
    const el = document.getElementById(options.mapElementId || 'shipmentMap');
    if (!el) return null;
    const origin = toLngLat(options.origin || [-6.105, 106.8847]);
    const destination = toLngLat(options.destination || [1.2654, 103.8198]);
    const current = toLngLat(options.currentPos || options.origin || [-6.105, 106.8847]);
    const map = createFlatMap(el, { center: origin, zoom: 5 });
    const masked = Boolean(options.maskLocalCoords);
    const bookingId = String(options.bookingId || '');
    const route = (options.originLabel || 'Pickup') + ' → ' + (options.destinationLabel || 'Delivery');
    const segments = options.routeGeometry?.segments?.length ? options.routeGeometry.segments
        : options.legSegments?.map((leg) => ({ transport_mode: leg.mode, status: 'PENDING', coordinates: [toLngLat(leg.from), toLngLat(leg.to)] }))
            || [{ transport_mode: options.defaultMovingMode, status: 'PENDING', coordinates: [origin, destination] }];
    const bounds = new maplibregl.LngLatBounds();
    const activeBounds = new maplibregl.LngLatBounds();
    const activeIndex = segments.findIndex(({ status }) => ['IN_TRANSIT', 'ARRIVED_HUB'].includes(status));
    segments.forEach(({ coordinates }) => coordinates?.forEach((point) => bounds.extend(point)));
    segments[activeIndex]?.coordinates?.forEach((point) => activeBounds.extend(point));
    const hubDots = [];

    let status = String(options.bookingStatus || options.initialSnapshot?.cargo_status || 'BOOKED').toUpperCase();
    let marker;
    let visibleMode;
    let updatePopup;
    let lastFrame;
    let disconnect;
    let animator;
    const originMarker = pin(map, origin, options.originLabel || 'Pickup', masked ? null : options.originAddress);
    const destinationMarker = pin(map, destination, options.destinationLabel || 'Delivery', masked ? null : options.destinationAddress, true);

    const renderTrail = () => {
        const history = terminal.has(status);
        const trail = history ? historySegments(segments, status) : segments;
        updateTrailLayers(map, sourceId, createTrailGeoJson(trail, history ? -1 : activeIndex, segments[activeIndex]?.status === 'ARRIVED_HUB' ? 1 : 0));
        const fit = history || activeBounds.isEmpty() ? bounds : activeBounds;
        if (!fit.isEmpty()) map.fitBounds(fit, { padding: 48, maxZoom: 10, duration: 550 });
        if (status === 'DELIVERED') {
            destinationMarker.getElement().classList.add('fc-corridor-delivered');
            destinationMarker.getElement().textContent = '✓';
        }
    };

    map.on('load', () => {
        mountTrailLayers(map, sourceId);
        applyFocusTrail(map, sourceId, options.routeGeometry, hubDots);
        renderTrail();
    });
    setMapResetAction(map, renderTrail);

    const updatePositionPopup = (frame, point) => {
        const hub = frame.leg_type === 'LAST_MILE' || frame.status === 'ARRIVED_HUB' ? destination : origin;
        const [lng, lat] = masked ? hub : point;
        updatePopup?.({ ...frame, latitude: lat, longitude: lng, tracking_number: options.trackingNumber || frame.tracking_number, route });
    };

    const applyFrame = (frame) => {
        if (!frame || frame.latitude == null || frame.longitude == null || terminal.has(status)) return;
        const mode = normalizeMode(frame.transport_mode);
        const isLocal = ['FIRST_MILE', 'LAST_MILE'].includes(frame.leg_type);
        const point = masked && isLocal ? (frame.leg_type === 'LAST_MILE' ? destination : origin) : [Number(frame.longitude), Number(frame.latitude)];
        if (!point.every(Number.isFinite)) return;
        lastFrame = frame;
        const heading = Number(frame.heading_degrees || 0);
        if (!marker || visibleMode !== mode) {
            marker?.remove();
            marker = createVehicleMarker(map, point, mode, heading);
            attachSonarPing(marker);
            updatePopup = bindVehiclePopup(marker);
            visibleMode = mode;
        } else if (!frame.geometry) {
            smoothMoveMarker(marker, point, heading);
        }
        if (!masked || !isLocal) animator?.syncFrame(frame);
        updatePositionPopup(frame, point);
    };

    const closeLive = () => {
        disconnect?.();
        animator?.stop();
        marker?.remove();
        marker = null;
    };

    const applySnapshot = (snapshot) => {
        if (!snapshot) return;
        if (snapshot.cargo_status) {
            status = snapshot.cargo_status;
            const badge = document.getElementById('liveBookingStatusBadge');
            if (badge) badge.textContent = status.replaceAll('_', ' ');
        }
        (snapshot.legs || []).forEach((leg) => {
            const seg = segments.find(({ leg_id }) => leg_id === leg.id);
            if (seg) seg.status = leg.status;
            const badge = document.querySelector('[data-leg-status-id="' + CSS.escape(leg.id) + '"]');
            if (badge) badge.textContent = leg.status.replaceAll('_', ' ');
        });
        if (terminal.has(status)) {
            closeLive();
            if (map.getSource(sourceId)) renderTrail();
            return;
        }
        applyFrame(snapshot.live);
    };

    const poll = async () => {
        if (!options.pollUrl || document.visibilityState === 'hidden' || terminal.has(status)) return;
        try {
            const response = await fetch(options.pollUrl, { headers: { Accept: 'application/json' } });
            if (response.ok) applySnapshot(await response.json());
        } catch {
            // The next poll can recover transient network failures.
        }
    };

    if (!terminal.has(status)) {
        animator = startRouteAnimator({
            map, sourceId, segments, getMarker: () => marker,
            onFrame(sample) {
                if (!lastFrame) return;
                updatePositionPopup({ ...lastFrame, fraction: sample.fraction, heading_degrees: sample.heading }, sample.lngLat);
            },
        });
        applyFrame(options.initialSnapshot?.live || {
            transport_mode: options.defaultMovingMode, latitude: current[1], longitude: current[0], status,
        });
        disconnect = connectFleetSocket({
            pusherKey: masked ? '' : options.pusherKey,
            useEcho: !masked,
            pusherHost: options.pusherHost,
            pusherPort: options.pusherPort,
            pollFn: options.pollUrl ? poll : null,
            pollIntervalMs: 1500,
            onEvent(frame) {
                if (!bookingId || String(frame?.cargo_booking_id) === bookingId) applyFrame(frame);
            },
        });
    } else if (status !== 'DELIVERED') {
        pin(map, current, status.replaceAll('_', ' '), null, true);
    }

    map.once('remove', () => {
        closeLive();
        originMarker.remove();
        destinationMarker.remove();
    });
    return map;
}

if (typeof window !== 'undefined') window.FastCargoLiveCorridorMap = { init: initLiveCorridorMap };
