import maplibregl from 'maplibre-gl';
import { createGlobeMap, setMapResetAction } from './globe-core.js';
import { createVehicleMarker, normalizeMode, setMarkerHeading, smoothMoveMarker } from './vehicle-markers.js';
import { bindVehiclePopup } from './vehicle-popup.js';
import { connectFleetSocket } from './telemetry-socket.js';
import { applyFocusTrail, buildCumulativePolyline, MODE_COLORS, mountTrailLayers, routeProgress, samplePolylineAt } from './route-animator.js';

const OVERVIEW_SRC = 'fc-fleet-overview-src';
const FOCUS_SRC = 'fc-fleet-focus-src';

export function initOperatorFleetMap(options = {}) {
    const mapEl = document.getElementById(options.mapElementId || 'fleetMap');
    if (!mapEl) return null;

    const entities = Array.isArray(options.entities) ? options.entities : [];
    const byKey = new Map(entities.map((e) => [e.key, e]));
    const initialCenter = Array.isArray(options.center) && options.center.length === 2
        ? [Number(options.center[0]), Number(options.center[1])]
        : [106.0, -1.0];
    const initialZoom = Number(options.zoom || 4.5);
    const map = createGlobeMap(mapEl, { center: initialCenter, zoom: initialZoom, pitch: 0 });
    const bounds = new maplibregl.LngLatBounds();
    const markers = {};
    const focusHubMarkers = [];
    let layersReady = false;
    let activeFilter = 'ALL';
    let focusedKey = null;
    let pollInFlight = false;
    const exitFocus = document.getElementById('ftExitFocusBtn');

    const buildOverviewGeoJson = () => {
        const features = [];
        entities.forEach((ent) => {
            if (activeFilter !== 'ALL' && ent.mode !== activeFilter) return;
            if (focusedKey) return;
            const segs = ent.overview_geometry?.segments || [];
            segs.forEach((seg) => {
                const coords = seg.coordinates || [];
                if (coords.length < 2) return;
                const mode = normalizeMode(seg.transport_mode || ent.mode);
                features.push({
                    type: 'Feature',
                    properties: { color: MODE_COLORS[mode] || '#38BDF8', opacity: focusedKey ? 0.18 : 0.72 },
                    geometry: { type: 'LineString', coordinates: coords },
                });
            });
        });
        return { type: 'FeatureCollection', features };
    };

    const syncOverviewAndFocus = () => {
        if (!layersReady) return;
        map.getSource(OVERVIEW_SRC)?.setData(buildOverviewGeoJson());
        const focused = focusedKey ? byKey.get(focusedKey) : null;
        applyFocusTrail(map, FOCUS_SRC, focused?.detailed_geometry || null, focusHubMarkers);
    };

    const syncSidebarSelection = (scroll = false) => {
        document.querySelectorAll('[data-fleet-item]').forEach((el) => {
            const on = focusedKey && el.dataset.key === focusedKey;
            el.classList.toggle('bg-cyan-glow/10', Boolean(on));
            el.classList.toggle('ring-1', Boolean(on));
            el.classList.toggle('ring-cyan-glow/50', Boolean(on));
            if (on && scroll) el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        });
    };

    const focusEntity = (key, scrollSidebar = false) => {
        if (!key || !byKey.has(key)) {
            focusedKey = null;
            setMapResetAction(map, null);
            if (exitFocus) exitFocus.hidden = true;
            Object.values(markers).forEach(({ marker }) => { if (marker.getPopup()?.isOpen()) marker.togglePopup(); });
            if (!bounds.isEmpty()) map.fitBounds(bounds, { padding: 48, maxZoom: 7, duration: 500 });
            syncSidebarSelection(false);
            syncOverviewAndFocus();
            return;
        }
        focusedKey = key;
        if (exitFocus) exitFocus.hidden = false;
        const ent = byKey.get(key);
        syncSidebarSelection(scrollSidebar);
        syncOverviewAndFocus();
        Object.entries(markers).forEach(([id, entry]) => {
            if (id !== key && entry.marker.getPopup()?.isOpen()) entry.marker.togglePopup();
        });
        const fBounds = new maplibregl.LngLatBounds();
        (ent.detailed_geometry?.segments || []).forEach((s) => (s.coordinates || []).forEach((c) => fBounds.extend(c)));
        const fitFocused = () => {
            if (!fBounds.isEmpty()) map.fitBounds(fBounds, { padding: 56, maxZoom: 9, duration: 500 });
            else map.flyTo({ center: [Number(ent.lng), Number(ent.lat)], zoom: 6.8, pitch: 0, duration: 500 });
        };
        setMapResetAction(map, fitFocused);
        fitFocused();
    };

    const simulations = new Map();

    const updateSimulation = (key, motion) => {
        const entry = markers[key];
        const fraction = routeProgress(motion.startedAt, motion.durationMs, motion.fraction);
        motion.fraction = fraction;
        const sample = samplePolylineAt(motion.polyline, fraction);
        if (!sample || !entry) return;
        entry.marker.setLngLat(sample.lngLat);
        setMarkerHeading(entry.marker, sample.heading);
        const progress = Math.round(fraction * 100);
        if (motion.progress !== progress) {
            motion.progress = progress;
            entry.updatePopup({ ...byKey.get(key), lng: sample.lngLat[0], lat: sample.lngLat[1], progress_pct: progress });
        }
    };

    const upsertMarker = (entity) => {
        const { key, lat, lng, mode, heading } = entity;
        if (!Number.isFinite(Number(lat)) || !Number.isFinite(Number(lng))) return;
        const lngLat = [Number(lng), Number(lat)];
        const normalizedMode = normalizeMode(mode);
        const segment = entity.position_source !== 'device_gps' && entity.detailed_geometry?.segments?.find(
            (item) => item.status === 'IN_TRANSIT' && item.started_at && item.duration_ms > 0 && item.coordinates?.length >= 2,
        );
        if (segment) {
            const previous = simulations.get(key);
            simulations.set(key, {
                legId: segment.leg_id,
                startedAt: segment.started_at,
                durationMs: segment.duration_ms,
                fraction: previous?.legId === segment.leg_id ? previous.fraction : 0,
                polyline: buildCumulativePolyline(segment.coordinates),
            });
        } else {
            simulations.delete(key);
        }

        if (markers[key]) {
            if (segment) updateSimulation(key, simulations.get(key));
            else smoothMoveMarker(markers[key].marker, lngLat, Number(heading || 0), 850);
            markers[key].mode = normalizedMode;
            markers[key].lngLat = lngLat;
            if (!segment) markers[key].updatePopup(entity);
            const el = markers[key].marker.getElement?.();
            if (el) el.style.display = (activeFilter === 'ALL' || normalizedMode === activeFilter) ? '' : 'none';
            return;
        }
        const marker = createVehicleMarker(map, lngLat, mode || 'SEA', Number(heading || 0));
        marker.getElement()?.addEventListener('click', () => focusEntity(key, true));
        const el = marker.getElement?.();
        if (el) el.style.display = (activeFilter === 'ALL' || normalizedMode === activeFilter) ? '' : 'none';
        markers[key] = { marker, mode: normalizedMode, lngLat, updatePopup: bindVehiclePopup(marker, entity) };
        if (segment) updateSimulation(key, simulations.get(key));
    };

    entities.forEach((ent) => {
        bounds.extend([Number(ent.lng), Number(ent.lat)]);
        (ent.overview_geometry?.segments || []).forEach((s) => (s.coordinates || []).forEach((c) => bounds.extend(c)));
        upsertMarker(ent);
    });

    map.on('load', () => {
        map.addSource(OVERVIEW_SRC, { type: 'geojson', data: { type: 'FeatureCollection', features: [] } });
        map.addLayer({ id: `${OVERVIEW_SRC}-line`, type: 'line', source: OVERVIEW_SRC, paint: { 'line-color': ['get', 'color'], 'line-width': 2.4, 'line-opacity': ['get', 'opacity'], 'line-dasharray': [4, 3] } });
        mountTrailLayers(map, FOCUS_SRC);
        layersReady = true;
        syncOverviewAndFocus();
        if (!bounds.isEmpty()) map.fitBounds(bounds, { padding: 48, maxZoom: 7, duration: 500 });
    });

    document.querySelectorAll('[data-fleet-item]').forEach((el) => {
        el.addEventListener('click', () => focusEntity(el.dataset.key, false));
    });

    document.querySelectorAll('[data-fleet-hub-focus]').forEach((el) => {
        el.addEventListener('click', () => {
            const lat = Number(el.dataset.lat);
            const lng = Number(el.dataset.lng);
            if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;
            focusedKey = null;
            if (exitFocus) exitFocus.hidden = true;
            syncSidebarSelection(false);
            syncOverviewAndFocus();
            document.querySelectorAll('[data-fleet-hub-focus]').forEach((card) => {
                const active = card === el;
                card.classList.toggle('ring-1', active);
                card.classList.toggle('ring-[#1A73FF]', active);
            });
            map.flyTo({ center: [lng, lat], zoom: 9.2, pitch: 0, duration: 550 });
            mapEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        });
    });

    document.querySelectorAll('[data-fleet-mode-filter]').forEach((btn) => {
        btn.addEventListener('click', () => {
            activeFilter = btn.dataset.fleetModeFilter || 'ALL';
            document.querySelectorAll('[data-fleet-mode-filter]').forEach((b) => {
                const on = b.dataset.fleetModeFilter === activeFilter;
                b.setAttribute('aria-pressed', String(on));
                if (b.classList.contains('op-map-glass-btn')) {
                    b.classList.toggle('is-active', on);
                } else {
                    b.className = `min-h-[44px] rounded-lg border px-3 text-xs font-semibold cursor-pointer transition ${on ? 'border-cyan-glow bg-cyan-glow/15 text-cyan-glow' : 'border-border-hairline bg-surface-2 text-ink-secondary'}`;
                }
            });
            document.querySelectorAll('[data-fleet-item]').forEach((el) => el.classList.toggle('hidden', activeFilter !== 'ALL' && el.dataset.mode !== activeFilter));
            Object.values(markers).forEach((entry) => {
                const el = entry.marker.getElement?.();
                if (el) el.style.display = (activeFilter === 'ALL' || entry.mode === activeFilter) ? '' : 'none';
            });
            if (focusedKey) {
                const focusedEnt = byKey.get(focusedKey);
                if (!focusedEnt || (activeFilter !== 'ALL' && normalizeMode(focusedEnt.mode) !== activeFilter)) {
                    focusEntity(null);
                    return;
                }
            }
            syncOverviewAndFocus();
        });
    });

    exitFocus?.addEventListener('click', () => focusEntity(null));

    const pollFleetTelemetry = async () => {
        if (!options.pollUrl || pollInFlight || document.visibilityState === 'hidden') return;
        pollInFlight = true;
        try {
            const resp = await fetch(options.pollUrl, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!resp.ok) return;
            const payload = await resp.json();
            if (!Array.isArray(payload?.entities)) return;
            payload.entities.forEach((nextEnt) => {
                const existing = byKey.get(nextEnt.key);
                if (existing) {
                    Object.assign(existing, nextEnt);
                    upsertMarker(existing);
                } else {
                    entities.push(nextEnt);
                    byKey.set(nextEnt.key, nextEnt);
                    upsertMarker(nextEnt);
                }
            });
            syncOverviewAndFocus();
        } catch {
            // Keep polling resilient across transient network drops.
        } finally {
            pollInFlight = false;
        }
    };

    const openSocket = typeof options.connectFleetSocket === 'function' ? options.connectFleetSocket : connectFleetSocket;
    const disconnect = openSocket({
        pusherKey: options.pusherKey || '',
        pusherHost: options.pusherHost || '',
        pusherPort: options.pusherPort || '6001',
        pollFn: options.pollUrl ? pollFleetTelemetry : null,
        pollIntervalMs: 3500,
        onEvent(data) {
            const bookingKey = data.cargo_booking_id ? `booking_${data.cargo_booking_id}` : null;
            const manifestKey = data.manifest_id ? `manifest_${data.manifest_id}` : null;
            const targets = [bookingKey ? byKey.get(bookingKey) : null, manifestKey ? byKey.get(manifestKey) : null].filter(Boolean);
            if (!targets.length) return;
            targets.forEach((ent) => {
                if (data.position_source === 'simulation') {
                    if (ent.position_source === 'device_gps' || !simulations.has(ent.key)) return;
                    updateSimulation(ent.key, simulations.get(ent.key));
                    return;
                }
                ent.position_source = data.position_source ?? ent.position_source;
                if (data.leg_id && Array.isArray(data.legs)) {
                    const activeStatuses = new Map(data.legs.map((leg) => [leg.id, leg.status]));
                    ent.detailed_geometry?.segments?.forEach((segment) => {
                        segment.status = activeStatuses.get(segment.leg_id) || segment.status;
                    });
                }
                ent.lat = Number(data.latitude ?? ent.lat);
                ent.lng = Number(data.longitude ?? ent.lng);
                ent.heading = Number(data.heading_degrees ?? ent.heading);
                ent.speed = data.speed_knots ?? ent.speed;
                ent.carrier_name = data.carrier_name || ent.carrier_name;
                ent.status = data.status || ent.status;
                ent.mode = normalizeMode(data.transport_mode || ent.mode);
                ent.progress_pct = data.fraction !== undefined ? Math.round(Number(data.fraction) * 100) : ent.progress_pct;
                upsertMarker(ent);
            });
        },
    });

    const animationTimer = setInterval(() => {
        if (document.visibilityState !== 'hidden') simulations.forEach((motion, key) => updateSimulation(key, motion));
    }, 120);

    map.once('remove', () => {
        clearInterval(animationTimer);
        disconnect?.();
    });
    return map;
}

if (typeof window !== 'undefined') window.FastCargoFleetTelemetryMap = { init: initOperatorFleetMap };
