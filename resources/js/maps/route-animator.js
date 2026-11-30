import maplibregl from 'maplibre-gl';
import { escapeHtml } from './globe-core.js';
import { attachSonarPing, normalizeMode, setMarkerHeading } from './vehicle-markers.js';
import { t, translateStatus } from '../ui/i18n.js';

export const MODE_COLORS = { TRUCK: '#F59E0B', SEA: '#38BDF8', AIR: '#818CF8' };

function haversineKm(a, b) {
    const r = 6371;
    const dLat = ((b[1] - a[1]) * Math.PI) / 180;
    const dLng = ((b[0] - a[0]) * Math.PI) / 180;
    const lat1 = (a[1] * Math.PI) / 180;
    const lat2 = (b[1] * Math.PI) / 180;
    const h = Math.sin(dLat / 2) ** 2 + Math.cos(lat1) * Math.cos(lat2) * Math.sin(dLng / 2) ** 2;
    return r * 2 * Math.atan2(Math.sqrt(h), Math.sqrt(1 - h));
}

function bearingDeg(a, b) {
    const dLng = ((b[0] - a[0]) * Math.PI) / 180;
    const lat1 = (a[1] * Math.PI) / 180;
    const lat2 = (b[1] * Math.PI) / 180;
    const y = Math.sin(dLng) * Math.cos(lat2);
    const x = Math.cos(lat1) * Math.sin(lat2) - Math.sin(lat1) * Math.cos(lat2) * Math.cos(dLng);
    return ((Math.atan2(y, x) * 180) / Math.PI + 360) % 360;
}

export function routeProgress(startedAt, durationMs, minimum = 0, now = Date.now()) {
    const start = typeof startedAt === 'number' ? startedAt : Date.parse(startedAt);
    const elapsed = Number.isFinite(start) && durationMs > 0 ? (now - start) / durationMs : 0;
    return Math.max(0, Math.min(1, Math.max(Number(minimum) || 0, elapsed)));
}

export function buildCumulativePolyline(coords) {
    const clean = Array.isArray(coords) ? coords.filter((p) => Array.isArray(p) && p.length >= 2) : [];
    const cum = [0];
    let totalKm = 0;
    for (let i = 1; i < clean.length; i += 1) {
        totalKm += haversineKm(clean[i - 1], clean[i]);
        cum.push(totalKm);
    }
    return { coords: clean, cum, totalKm };
}

export function samplePolylineAt(poly, fraction) {
    const { coords, cum, totalKm } = poly;
    if (coords.length === 0) return null;
    if (coords.length === 1 || totalKm < 1e-4) {
        return { lngLat: coords[0], heading: 0, passedCoords: coords, remainingCoords: coords };
    }
    const clamped = Math.max(0, Math.min(1, Number(fraction) || 0));
    const target = clamped * totalKm;
    let idx = 0;
    for (let i = 0; i < cum.length - 1; i += 1) {
        if (target <= cum[i + 1] || i === cum.length - 2) { idx = i; break; }
    }
    const span = cum[idx + 1] - cum[idx];
    const t = span > 0 ? (target - cum[idx]) / span : 1;
    const p1 = coords[idx];
    const p2 = coords[idx + 1];
    const pt = [p1[0] + (p2[0] - p1[0]) * t, p1[1] + (p2[1] - p1[1]) * t];
    return {
        lngLat: pt,
        heading: bearingDeg(p1, p2),
        passedCoords: [...coords.slice(0, idx + 1), pt],
        remainingCoords: [pt, ...coords.slice(idx + 1)],
    };
}

export function createTrailGeoJson(segments = [], activeIndex = -1, activeFraction = 0) {
    const features = [];
    segments.forEach((seg, idx) => {
        const coords = Array.isArray(seg?.coordinates) ? seg.coordinates : [];
        if (coords.length < 2) return;
        const mode = normalizeMode(seg.transport_mode || seg.mode);
        const color = seg.color || MODE_COLORS[mode] || '#38BDF8';
        const status = String(seg.status || '').toUpperCase();

        if (idx === activeIndex && activeFraction > 0 && activeFraction < 1) {
            const sample = samplePolylineAt(buildCumulativePolyline(coords), activeFraction);
            if (sample?.passedCoords?.length >= 2) {
                features.push({ type: 'Feature', properties: { state: 'passed', mode, color: '#10B981' }, geometry: { type: 'LineString', coordinates: sample.passedCoords } });
            }
            if (sample?.remainingCoords?.length >= 2) {
                features.push({ type: 'Feature', properties: { state: 'active', mode, color }, geometry: { type: 'LineString', coordinates: sample.remainingCoords } });
            }
            return;
        }

        const state = status === 'COMPLETED' || (idx === activeIndex && activeFraction >= 1) || (activeIndex >= 0 && idx < activeIndex)
            ? 'passed'
            : (idx === activeIndex || status === 'IN_TRANSIT' || status === 'ARRIVED_HUB' ? 'active' : 'pending');
        features.push({
            type: 'Feature',
            properties: { state, mode, color: state === 'passed' ? '#10B981' : color },
            geometry: { type: 'LineString', coordinates: coords },
        });
    });
    return { type: 'FeatureCollection', features };
}

export function mountTrailLayers(map, sourceId) {
    if (!map || map.getSource(sourceId)) return;
    map.addSource(sourceId, { type: 'geojson', data: { type: 'FeatureCollection', features: [] } });
    map.addLayer({
        id: `${sourceId}-pending`, type: 'line', source: sourceId,
        filter: ['==', ['get', 'state'], 'pending'],
        paint: { 'line-color': ['get', 'color'], 'line-width': 3, 'line-opacity': 0.82, 'line-dasharray': [3, 3] },
    });
    map.addLayer({
        id: `${sourceId}-passed`, type: 'line', source: sourceId,
        filter: ['==', ['get', 'state'], 'passed'],
        paint: { 'line-color': '#10B981', 'line-width': 3.5, 'line-opacity': 0.95 },
    });
    map.addLayer({
        id: `${sourceId}-active-glow`, type: 'line', source: sourceId,
        filter: ['==', ['get', 'state'], 'active'],
        paint: { 'line-color': ['get', 'color'], 'line-width': 9, 'line-blur': 4, 'line-opacity': 0.35 },
    });
    map.addLayer({
        id: `${sourceId}-active-core`, type: 'line', source: sourceId,
        filter: ['==', ['get', 'state'], 'active'],
        paint: { 'line-color': ['get', 'color'], 'line-width': 3.5, 'line-opacity': 0.98 },
    });
}

export function updateTrailLayers(map, sourceId, geoJson) {
    const src = map?.getSource?.(sourceId);
    if (src) src.setData(geoJson);
}

export function renderFocusHubDots(map, hubs = [], markerStore = []) {
    markerStore.splice(0).forEach((m) => m.remove());
    hubs.forEach((hub) => {
        if (!Number.isFinite(Number(hub.lat)) || !Number.isFinite(Number(hub.lng))) return;
        const dot = document.createElement('div');
        dot.style.cssText = 'width:11px;height:11px;border-radius:9999px;background:#38BDF8;border:2px solid #F8FAFC;box-shadow:0 0 8px rgba(56,189,248,0.85);';
        const hubType = hub.type ? t(`maps.hub_type.${String(hub.type).toUpperCase()}`, hub.type) : '';
        const hubStatus = hub.status ? translateStatus(hub.status) : '';
        const marker = new maplibregl.Marker({ element: dot })
            .setLngLat([Number(hub.lng), Number(hub.lat)])
            .setPopup(new maplibregl.Popup({ offset: 10 }).setHTML(`<strong>${escapeHtml(hub.label || hub.name || hub.city || '')}</strong><br>${escapeHtml([hubType, hubStatus].filter(Boolean).join(' · '))}`))
            .addTo(map);
        markerStore.push(marker);
    });
}

export function applyFocusTrail(map, sourceId, focusedGeometry, markerStore = []) {
    const focused = focusedGeometry?.geometry || focusedGeometry;
    if (focused?.segments?.length) {
        const actIdx = focused.segments.findIndex((s) => ['IN_TRANSIT', 'ARRIVED_HUB'].includes(String(s.status || '').toUpperCase()));
        let frac = 0;
        if (actIdx >= 0) {
            const activeSeg = focused.segments[actIdx];
            if (String(activeSeg.status || '').toUpperCase() === 'ARRIVED_HUB') frac = 1;
            else if (activeSeg.started_at && Number(activeSeg.duration_ms) > 0) {
                frac = routeProgress(activeSeg.started_at, Number(activeSeg.duration_ms));
            }
        }
        updateTrailLayers(map, sourceId, createTrailGeoJson(focused.segments, actIdx, frac));
        renderFocusHubDots(map, focused.hubs || [], markerStore);
    } else {
        updateTrailLayers(map, sourceId, { type: 'FeatureCollection', features: [] });
        renderFocusHubDots(map, [], markerStore);
    }
}

export function startRouteAnimator(options = {}) {
    const { map, sourceId, segments = [], getMarker, getLockFollow, onFrame } = options;
    let rafId = null;
    let state = {
        legId: null,
        activeIndex: segments.findIndex((s) => ['IN_TRANSIT', 'ARRIVED_HUB'].includes(String(s.status || '').toUpperCase())),
        poly: null,
        startedAtMs: 0,
        durationMs: 0,
        fraction: 0,
        heading: 0,
        mode: 'SEA',
        lastCenterTs: 0,
        sonarSet: false,
    };

    const setGeometry = (coords, startedAt, durationMs, fraction, mode) => {
        state.poly = buildCumulativePolyline(coords);
        state.startedAtMs = startedAt ? Date.parse(startedAt) : 0;
        state.durationMs = Number(durationMs || 0);
        state.fraction = Math.max(0, Math.min(1, Number(fraction || 0)));
        state.mode = normalizeMode(mode);
    };

    const syncFrame = (frame) => {
        if (!frame) return;
        const sameLeg = frame.leg_id && frame.leg_id === state.legId;
        const previousFraction = sameLeg ? state.fraction : 0;
        if (frame.leg_id) {
            state.legId = frame.leg_id;
            const idx = segments.findIndex((s) => s.leg_id === frame.leg_id);
            if (idx >= 0) state.activeIndex = idx;
        }
        const fallbackCoords = state.activeIndex >= 0 ? segments[state.activeIndex]?.coordinates : null;
        const coords = Array.isArray(frame.geometry) && frame.geometry.length >= 2 ? frame.geometry : fallbackCoords;
        if (Array.isArray(coords) && coords.length >= 2) {
            const segment = segments[state.activeIndex];
            const fraction = frame.fraction ?? (frame.total_steps ? frame.step / frame.total_steps : 0);
            setGeometry(coords, frame.started_at ?? segment?.started_at, frame.duration_ms ?? segment?.duration_ms,
                Math.max(previousFraction, Number(fraction) || 0), frame.transport_mode);
        }
    };

    const tick = (nowTs) => {
        if (state.poly && state.poly.coords.length >= 2) {
            const t = routeProgress(state.startedAtMs || null, state.durationMs, state.fraction);
            state.fraction = t;
            const sample = samplePolylineAt(state.poly, t);
            const marker = typeof getMarker === 'function' ? getMarker() : null;
            if (sample && marker) {
                marker.setLngLat(sample.lngLat);
                setMarkerHeading(marker, sample.heading || state.heading);
                if (!state.sonarSet) {
                    attachSonarPing(marker);
                    state.sonarSet = true;
                }
                if (typeof getLockFollow === 'function' && getLockFollow() && nowTs - state.lastCenterTs > 120) {
                    state.lastCenterTs = nowTs;
                    map?.easeTo?.({ center: sample.lngLat, duration: 120 });
                }
            }
            if (map && sourceId && state.activeIndex >= 0) {
                updateTrailLayers(map, sourceId, createTrailGeoJson(segments, state.activeIndex, t));
            }
            if (typeof onFrame === 'function' && sample) onFrame({ ...sample, fraction: t });
        }
        rafId = requestAnimationFrame(tick);
    };

    rafId = requestAnimationFrame(tick);
    return {
        syncFrame,
        pause: () => { state.poly = null; },
        stop: () => { if (rafId) cancelAnimationFrame(rafId); rafId = null; },
        getCurrentLngLat: () => (state.poly ? samplePolylineAt(state.poly, state.fraction)?.lngLat : null),
    };
}

if (typeof window !== 'undefined') {
    window.FastCargoRouteAnimator = {
        MODE_COLORS, buildCumulativePolyline, samplePolylineAt, createTrailGeoJson, mountTrailLayers, updateTrailLayers, renderFocusHubDots, applyFocusTrail, startRouteAnimator,
    };
}
