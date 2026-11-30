import maplibregl from 'maplibre-gl';
import { createFlatMap, escapeHtml, setMapResetAction } from './globe-core.js';
import { attachSonarPing, createVehicleMarker, normalizeMode, smoothMoveMarker } from './vehicle-markers.js';
import { bindVehiclePopup } from './vehicle-popup.js';
import { connectFleetSocket } from './telemetry-socket.js';
import { applyFocusTrail, createTrailGeoJson, mountTrailLayers, startRouteAnimator, updateTrailLayers } from './route-animator.js';
import { t, translateStatus } from '../ui/i18n.js';
import { initLiveGpsPush } from '../operator/live-gps-push.js';

const sourceId = 'fc-live-corridor-src';
const terminal = new Set(['DELIVERED', 'CANCELLED', 'FAILED']);
const toLngLat = ([lat, lng]) => [Number(lng), Number(lat)];

const STATUS_TONE_MAP = {
    DELIVERED: 'emerald', COMPLETED: 'emerald', PAID_SETTLED: 'emerald', ARRIVED: 'emerald',
    CUSTOMS_CLEARED: 'emerald', GREEN_CLEARED: 'emerald', GREEN_CHANNEL: 'emerald', GREEN: 'emerald',
    IN_TRANSIT: 'cyan', DISPATCHED: 'cyan', BOOKED: 'cyan', PICKED_UP: 'cyan', GATE_IN: 'cyan', SAILING: 'cyan',
    ARRIVED_HUB: 'cyan', OUT_FOR_DELIVERY: 'cyan', HANDED_OVER: 'cyan', ASSIGNED: 'cyan',
    CUSTOMS: 'indigo', CUSTOMS_INSPECTION: 'indigo', MANIFESTED: 'indigo', SEALED: 'indigo', LOCKED_SEALED: 'indigo',
    PENDING: 'amber', UNPAID: 'amber', WEATHER_HOLD: 'amber', CUSTOMS_HOLD: 'amber',
    YELLOW_CHANNEL: 'amber', YELLOW: 'amber', REFUNDED: 'amber', PARTIALLY_PAID: 'amber',
    CANCELLED: 'crimson', FAILED: 'crimson', REJECTED: 'crimson', CLAIM_HOLD: 'crimson',
    BREACHED: 'crimson', RED_CHANNEL: 'crimson', RED: 'crimson', OVERDUE: 'crimson',
};
const TONE_BADGE_CLASSES = ['fc-badge-cyan', 'fc-badge-emerald', 'fc-badge-indigo', 'fc-badge-amber', 'fc-badge-crimson', 'fc-badge-slate'];
const TONE_DOT_CLASSES = {
    cyan: 'bg-cyan-glow',
    emerald: 'bg-emerald-glow',
    indigo: 'bg-indigo-glow',
    amber: 'bg-amber-glow',
    crimson: 'bg-crimson-glow',
    slate: 'bg-ink-muted',
};

function resolveStatusTone(rawStatus) {
    const key = String(rawStatus || '').trim().toUpperCase().replace(/[\s-]+/g, '_');
    return STATUS_TONE_MAP[key] || 'slate';
}

function updateStatusBadge(badge, rawStatus) {
    if (!badge || !rawStatus) return;
    const tone = resolveStatusTone(rawStatus);
    const text = translateStatus(rawStatus);
    TONE_BADGE_CLASSES.forEach((cls) => badge.classList.remove(cls));
    badge.classList.add(`fc-badge-${tone}`);
    const dot = badge.querySelector('.rounded-full');
    if (dot) {
        Object.values(TONE_DOT_CLASSES).forEach((cls) => dot.classList.remove(cls));
        dot.classList.add(TONE_DOT_CLASSES[tone] || 'bg-ink-muted');
        const labelSpan = dot.nextElementSibling;
        if (labelSpan) {
            labelSpan.textContent = text;
            return;
        }
        const span = document.createElement('span');
        span.textContent = text;
        badge.appendChild(span);
        return;
    }
    const innerSpan = badge.querySelector('span:last-child');
    if (innerSpan) innerSpan.textContent = text;
    else badge.textContent = text;
}

function pin(map, point, title, address, end = false, color = null) {
    const dot = document.createElement('button');
    dot.type = 'button';
    dot.className = 'fc-corridor-pin';
    dot.style.setProperty('--pin-color', color || (end ? '#f43f5e' : '#10b981'));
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
    const route = (options.originLabel || t('maps.corridor.pickup', 'Pickup')) + ' → ' + (options.destinationLabel || t('maps.corridor.delivery', 'Delivery'));
    const segments = options.routeGeometry?.segments?.length ? options.routeGeometry.segments
        : options.legSegments?.map((leg) => ({ transport_mode: leg.mode, status: 'PENDING', coordinates: [toLngLat(leg.from), toLngLat(leg.to)] }))
            || [{ transport_mode: options.defaultMovingMode, status: 'PENDING', coordinates: [origin, destination] }];
    const bounds = new maplibregl.LngLatBounds();
    let activeIndex = segments.findIndex(({ status: st }) => ['IN_TRANSIT', 'ARRIVED_HUB'].includes(st));
    segments.forEach(({ coordinates }) => coordinates?.forEach((point) => bounds.extend(point)));
    const getActiveBounds = () => {
        const b = new maplibregl.LngLatBounds();
        const seg = activeIndex >= 0 ? segments[activeIndex] : null;
        seg?.coordinates?.forEach((point) => {
            if (Array.isArray(point) && point.length >= 2 && Number.isFinite(Number(point[0])) && Number.isFinite(Number(point[1]))) {
                b.extend([Number(point[0]), Number(point[1])]);
            }
        });
        return b;
    };
    const hubDots = [];

    let status = String(options.bookingStatus || options.initialSnapshot?.cargo_status || 'BOOKED').toUpperCase();
    let currentActiveLegId = segments[activeIndex]?.leg_id || options.initialSnapshot?.active_leg_id || null;
    let lastLegsSignature = segments.map((s) => `${s.leg_id || ''}:${s.status || ''}`).join('|');
    let operatorRefreshInFlight = false;
    let marker;
    let visibleMode;
    let updatePopup;
    let lastFrame;
    let disconnect;
    let stoppedMarker;
    let animator;
    const originMarker = pin(map, origin, options.originLabel || t('maps.corridor.pickup', 'Pickup'), masked ? null : options.originAddress);
    const destinationMarker = pin(map, destination, options.destinationLabel || t('maps.corridor.delivery', 'Delivery'), masked ? null : options.destinationAddress, true);

    const eventMarkers = masked ? [] : [...(options.history || [])].reverse().map((event, index, events) => {
        const latest = index === events.length - 1;
        const time = event.time ? new Date(event.time).toLocaleString() : '';
        const title = latest ? `${options.lastEventLabel} · ${event.status}` : event.status;
        const details = [event.event, event.source, time, event.point.map((coordinate) => coordinate.toFixed(5)).reverse().join(', ')].filter(Boolean).join(' · ');
        const marker = pin(map, event.point, title, details, false, event.incident ? '#ea580c' : latest ? '#2563eb' : '#475569');
        marker.getElement().setAttribute('aria-label', `${title} · ${event.event} · ${time}`);
        return marker;
    });

    const fitLegCamera = (legId, fallbackGeometry = null) => {
        const seg = segments.find((s) => s.leg_id === legId);
        const coords = Array.isArray(fallbackGeometry) && fallbackGeometry.length >= 2
            ? fallbackGeometry
            : (Array.isArray(seg?.coordinates) && seg.coordinates.length >= 2 ? seg.coordinates : null);
        if (!coords) return;
        const legBounds = new maplibregl.LngLatBounds();
        coords.forEach((pt) => {
            if (Array.isArray(pt) && pt.length >= 2 && Number.isFinite(Number(pt[0])) && Number.isFinite(Number(pt[1]))) {
                legBounds.extend([Number(pt[0]), Number(pt[1])]);
            }
        });
        if (!legBounds.isEmpty()) {
            map.fitBounds(legBounds, { padding: 56, maxZoom: 11, duration: 700 });
        }
    };

    const refreshOperatorLegTable = async () => {
        const container = document.getElementById('operatorLegChainCard');
        if (!container || operatorRefreshInFlight) return;
        operatorRefreshInFlight = true;
        try {
            const cleanUrl = new URL(window.location.href);
            ['reroute', 'excluded_hub', 'excluded_route', 'reroute_booking'].forEach((p) => cleanUrl.searchParams.delete(p));
            const res = await fetch(cleanUrl.toString(), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
                credentials: 'same-origin',
            });
            if (!res.ok) return;
            const html = await res.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const fresh = doc.getElementById('operatorLegChainCard');
            if (fresh) {
                container.querySelectorAll('[data-gps-push-url]').forEach((btn) => btn.dispatchEvent(new Event('fastcargo:gps-dispose')));
                container.innerHTML = fresh.innerHTML;
                initLiveGpsPush();
            }
        } catch {
            // Transient refresh error will retry on next status change.
        } finally {
            operatorRefreshInFlight = false;
        }
    };

    const renderMilestones = (events) => {
        const feed = document.querySelector('[data-milestone-feed]');
        if (!feed || !Array.isArray(events) || events.length === 0) return;
        const isCustomer = feed.getAttribute('data-milestone-feed') === 'customer';
        feed.innerHTML = events.map((ev) => {
            const statusText = escapeHtml(translateStatus(ev.current_status || ''));
            const timeText = escapeHtml(ev.formatted_time || '');
            const titleText = escapeHtml(ev.event_name || '');
            const metadata = escapeHtml(ev.display_metadata || '');
            const coordsHtml = isCustomer && ev.latitude != null && ev.longitude != null
                ? `<div class="font-mono text-[11px] tabular-nums text-ink-muted">${Number(ev.latitude).toFixed(4)}, ${Number(ev.longitude).toFixed(4)}</div>`
                : '';
            const cardClass = isCustomer
                ? 'rounded-xl border border-slate-200 bg-slate-50 p-3 space-y-1'
                : 'rounded-xl border border-border-subtle bg-surface-2/60 p-3 space-y-1.5';
            const tone = resolveStatusTone(ev.current_status);
            return `
                <div class="${cardClass}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="fc-badge fc-badge-${tone} text-[10px] font-mono uppercase">${statusText}</span>
                        <span class="font-mono text-[11px] tabular-nums text-ink-muted">${timeText}</span>
                    </div>
                    <h4 class="text-xs font-semibold text-ink-primary">${titleText}</h4>
                    ${metadata ? `<p class="text-[11px] text-ink-muted">${metadata}</p>` : ''}
                    ${coordsHtml}
                </div>
            `;
        }).join('');
    };

    const renderTrail = () => {
        const history = terminal.has(status);
        const trail = history ? historySegments(segments, status) : segments;
        const currentIdx = segments.findIndex(({ status: st }) => ['IN_TRANSIT', 'ARRIVED_HUB'].includes(st));
        if (currentIdx >= 0) activeIndex = currentIdx;
        const currentActiveBounds = getActiveBounds();
        updateTrailLayers(map, sourceId, createTrailGeoJson(trail, history ? -1 : activeIndex, segments[activeIndex]?.status === 'ARRIVED_HUB' ? 1 : 0));
        const fit = history || currentActiveBounds.isEmpty() ? bounds : currentActiveBounds;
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

    const onLegCardClick = (ev) => {
        const trigger = ev.target?.closest?.('[data-corridor-focus-leg]');
        if (!trigger) return;
        const legId = trigger.getAttribute('data-corridor-focus-leg');
        if (!legId) return;
        document.querySelectorAll('[data-corridor-focus-leg]').forEach((node) => {
            const active = node === trigger;
            node.setAttribute('aria-pressed', String(active));
            node.classList.toggle('bg-blue-50/70', active);
            node.classList.toggle('ring-1', active);
            node.classList.toggle('ring-blue-300', active);
        });
        fitLegCamera(legId);
    };
    document.addEventListener('click', onLegCardClick);

    const updatePositionPopup = (frame, point) => {
        const hub = frame.leg_type === 'LAST_MILE' || frame.status === 'ARRIVED_HUB' ? destination : origin;
        const [lng, lat] = masked ? hub : point;
        updatePopup?.({ ...frame, latitude: lat, longitude: lng, tracking_number: options.trackingNumber || frame.tracking_number, route });
    };

    const syncLegsMetadata = (legsPayload, nextCargoStatus) => {
        let changed = false;
        if (nextCargoStatus) {
            const normalized = String(nextCargoStatus).toUpperCase();
            if (normalized !== status) {
                status = normalized;
                changed = true;
            }
            const badge = document.getElementById('liveBookingStatusBadge');
            if (badge) updateStatusBadge(badge, status);
        }
        if (Array.isArray(legsPayload) && legsPayload.length > 0) {
            legsPayload.forEach((leg) => {
                const seg = segments.find(({ leg_id }) => leg_id === leg.id);
                if (seg && leg.status) seg.status = leg.status;
                const badge = document.querySelector('[data-leg-status-id="' + CSS.escape(leg.id) + '"]');
                if (badge && leg.status) updateStatusBadge(badge, leg.status);
            });
            const sig = segments.map((s) => `${s.leg_id || ''}:${s.status || ''}`).join('|');
            if (sig !== lastLegsSignature) {
                lastLegsSignature = sig;
                changed = true;
            }
            const nextIdx = segments.findIndex(({ status: st }) => ['IN_TRANSIT', 'ARRIVED_HUB'].includes(st));
            if (nextIdx >= 0) activeIndex = nextIdx;
        }
        return changed;
    };

    const stopAtLastPosition = () => {
        if (status !== 'CANCELLED' || stoppedMarker) return;
        const frame = lastFrame || options.initialSnapshot?.live;
        const point = marker?.getLngLat() ?? (frame?.longitude != null && frame?.latitude != null
            ? [Number(frame.longitude), Number(frame.latitude)]
            : current);
        stoppedMarker = pin(map, point, translateStatus(status), null, true);
    };

    const closeLive = () => {
        disconnect?.();
        animator?.stop();
        marker?.remove();
        marker = null;
    };

    const applyFrame = (frame, fromSocket = false) => {
        if (!frame) return;

        const simulation = frame.position_source === 'simulation';
        const frameIndex = segments.findIndex(({ leg_id }) => leg_id === frame.leg_id);
        const sameLeg = frame.leg_id && frame.leg_id === lastFrame?.leg_id;
        if (simulation && ((frameIndex >= 0 && frameIndex < activeIndex)
            || (frameIndex >= 0 && ['ARRIVED_HUB', 'COMPLETED', 'HANDED_OVER', 'FAILED', 'CANCELLED'].includes(segments[frameIndex].status))
            || (sameLeg && lastFrame.position_source === 'device_gps'))) {
            return;
        }
        if (sameLeg && frame.recorded_at && lastFrame.recorded_at
            && Date.parse(frame.recorded_at) < Date.parse(lastFrame.recorded_at)) {
            return;
        }

        const metaChanged = syncLegsMetadata(frame.legs, frame.cargo_status);

        if (terminal.has(status) || String(frame.status || '').toUpperCase() === 'DELIVERED') {
            status = String(frame.cargo_status || frame.status || status).toUpperCase();
            const badge = document.getElementById('liveBookingStatusBadge');
            if (badge) updateStatusBadge(badge, status);
            stopAtLastPosition();
            closeLive();
            if (map.getSource(sourceId)) renderTrail();
            if (fromSocket) {
                poll();
                refreshOperatorLegTable();
            }
            return;
        }

        if (frame.latitude == null || frame.longitude == null) {
            if (fromSocket && metaChanged) {
                poll();
                refreshOperatorLegTable();
            }
            return;
        }

        const mode = normalizeMode(frame.transport_mode);
        const isLocal = ['FIRST_MILE', 'LAST_MILE'].includes(frame.leg_type);
        const point = masked && isLocal ? (frame.leg_type === 'LAST_MILE' ? destination : origin) : [Number(frame.longitude), Number(frame.latitude)];
        if (!point.every(Number.isFinite)) return;
        lastFrame = frame;
        const heading = Number(frame.heading_degrees || 0);

        const legChanged = Boolean(frame.leg_id && frame.leg_id !== currentActiveLegId);
        if (legChanged) {
            currentActiveLegId = frame.leg_id;
            const nextIdx = segments.findIndex((s) => s.leg_id === frame.leg_id);
            if (nextIdx >= 0) activeIndex = nextIdx;
            if (!masked || !isLocal) {
                fitLegCamera(frame.leg_id, frame.geometry);
            }
        }

        const isGps = frame.position_source === 'device_gps';
        if (isGps) animator?.pause();
        const hasAnimatorPath = Boolean(!isGps && animator && (!masked || !isLocal) && (
            (Array.isArray(frame.geometry) && frame.geometry.length >= 2)
            || (activeIndex >= 0 && segments[activeIndex]?.coordinates?.length >= 2)
        ));

        if (!marker || visibleMode !== mode) {
            marker?.remove();
            marker = createVehicleMarker(map, point, mode, heading);
            attachSonarPing(marker);
            updatePopup = bindVehiclePopup(marker);
            visibleMode = mode;
        } else if (!hasAnimatorPath) {
            smoothMoveMarker(marker, point, heading);
        }

        if (hasAnimatorPath) animator?.syncFrame(frame);
        updatePositionPopup(frame, point);

        if (fromSocket && (metaChanged || legChanged || ['ARRIVED_HUB', 'COMPLETED', 'DELIVERED'].includes(String(frame.status || '').toUpperCase()))) {
            poll();
            refreshOperatorLegTable();
        }
    };

    const applyPersistedAnimation = () => {
        const segment = segments[activeIndex];
        if (!segment || !['IN_TRANSIT', 'ARRIVED_HUB'].includes(segment.status)) return;
        const point = segment.coordinates?.[0] || current;
        applyFrame({
            transport_mode: segment.transport_mode || options.defaultMovingMode,
            leg_id: segment.leg_id,
            leg_type: segment.leg_type,
            latitude: point[1],
            longitude: point[0],
            started_at: segment.started_at,
            duration_ms: segment.duration_ms,
            fraction: segment.status === 'ARRIVED_HUB' ? 1 : 0,
            position_source: segment.status === 'ARRIVED_HUB' ? 'hub' : 'simulation',
            status: segment.status,
        });
    };

    const applySnapshot = (snapshot) => {
        if (!snapshot) return;
        const metaChanged = syncLegsMetadata(snapshot.legs, snapshot.cargo_status);
        if (Array.isArray(snapshot.events)) {
            renderMilestones(snapshot.events);
        }
        if (metaChanged) {
            refreshOperatorLegTable();
        }
        if (terminal.has(status)) {
            stopAtLastPosition();
            closeLive();
            if (map.getSource(sourceId)) renderTrail();
            return;
        }
        if (snapshot.live) {
            applyFrame(snapshot.live, false);
        } else {
            applyPersistedAnimation();
        }
    };

    const poll = async () => {
        if (!options.pollUrl || document.visibilityState === 'hidden') return;
        try {
            const response = await fetch(options.pollUrl, { headers: { Accept: 'application/json' } });
            if (response.ok) applySnapshot(await response.json());
        } catch {
            // The next poll can recover transient network failures.
        }
    };

    let safetyPollTimer = null;
    if (!terminal.has(status)) {
        animator = startRouteAnimator({
            map, sourceId, segments, getMarker: () => marker,
            onFrame(sample) {
                if (!lastFrame) return;
                updatePositionPopup({ ...lastFrame, fraction: sample.fraction, heading_degrees: sample.heading }, sample.lngLat);
            },
        });
        if (options.initialSnapshot?.live) {
            applyFrame(options.initialSnapshot.live, false);
        } else {
            applyPersistedAnimation();
        }
        disconnect = connectFleetSocket({
            pusherKey: masked ? '' : options.pusherKey,
            bookingId,
            pusherHost: options.pusherHost,
            pusherPort: options.pusherPort,
            pollFn: options.pollUrl ? poll : null,
            pollIntervalMs: 1500,
            onEvent(frame) {
                if (!bookingId || String(frame?.cargo_booking_id) === bookingId) applyFrame(frame, true);
            },
        });
        if (options.pollUrl) {
            safetyPollTimer = setInterval(() => {
                if (!terminal.has(status) && document.visibilityState !== 'hidden') poll();
            }, 6000);
        }
    } else if (status === 'CANCELLED') {
        stopAtLastPosition();
    } else if (status !== 'DELIVERED') {
        stoppedMarker = pin(map, current, translateStatus(status), null, true);
    }

    map.once('remove', () => {
        if (safetyPollTimer) clearInterval(safetyPollTimer);
        document.removeEventListener('click', onLegCardClick);
        closeLive();
        stoppedMarker?.remove();
        originMarker.remove();
        destinationMarker.remove();
        eventMarkers.forEach((eventMarker) => eventMarker.remove());
    });
    return map;
}

if (typeof window !== 'undefined') window.FastCargoLiveCorridorMap = { init: initLiveCorridorMap };
