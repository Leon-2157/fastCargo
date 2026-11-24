import maplibregl from 'maplibre-gl';
import { createGlobeMap, setMapResetAction } from './globe-core.js';
import { createVehicleMarker, normalizeMode, smoothMoveMarker } from './vehicle-markers.js';
import { bindVehiclePopup } from './vehicle-popup.js';
import { connectFleetSocket } from './telemetry-socket.js';
import { applyFocusTrail, MODE_COLORS, mountTrailLayers } from './route-animator.js';

const OVERVIEW_SRC = 'fc-fleet-overview-src';
const FOCUS_SRC = 'fc-fleet-focus-src';

export function initOperatorFleetMap(options = {}) {
    const mapEl = document.getElementById(options.mapElementId || 'fleetMap');
    if (!mapEl) return null;

    const entities = Array.isArray(options.entities) ? options.entities : [];
    const byKey = new Map(entities.map((e) => [e.key, e]));
    const map = createGlobeMap(mapEl, { center: [106.0, -1.0], zoom: 4.5, pitch: 0 });
    const bounds = new maplibregl.LngLatBounds();
    const markers = {};
    const focusHubMarkers = [];
    let layersReady = false;
    let activeFilter = 'ALL';
    let focusedKey = null;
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

    const upsertMarker = (entity) => {
        const { key, lat, lng, mode, heading } = entity;
        if (!Number.isFinite(Number(lat)) || !Number.isFinite(Number(lng))) return;
        const lngLat = [Number(lng), Number(lat)];
        if (markers[key]) {
            smoothMoveMarker(markers[key].marker, lngLat, Number(heading || 0), 850);
            markers[key].lngLat = lngLat;
            markers[key].updatePopup(entity);
            return;
        }
        const marker = createVehicleMarker(map, lngLat, mode || 'SEA', Number(heading || 0));
        marker.getElement()?.addEventListener('click', () => focusEntity(key, true));
        markers[key] = { marker, mode: normalizeMode(mode), lngLat, updatePopup: bindVehiclePopup(marker, entity) };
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

    document.querySelectorAll('[data-fleet-mode-filter]').forEach((btn) => {
        btn.addEventListener('click', () => {
            activeFilter = btn.dataset.fleetModeFilter || 'ALL';
            document.querySelectorAll('[data-fleet-mode-filter]').forEach((b) => {
                const on = b.dataset.fleetModeFilter === activeFilter;
                b.className = `min-h-[44px] rounded-lg border px-3 text-xs font-semibold cursor-pointer transition ${on ? 'border-cyan-glow bg-cyan-glow/15 text-cyan-glow' : 'border-border-hairline bg-surface-2 text-ink-secondary'}`;
            });
            document.querySelectorAll('[data-fleet-item]').forEach((el) => el.classList.toggle('hidden', activeFilter !== 'ALL' && el.dataset.mode !== activeFilter));
            Object.values(markers).forEach((entry) => {
                const el = entry.marker.getElement?.();
                if (el) el.style.display = (activeFilter === 'ALL' || entry.mode === activeFilter) ? '' : 'none';
            });
            syncOverviewAndFocus();
        });
    });

    exitFocus?.addEventListener('click', () => focusEntity(null));

    const openSocket = typeof options.connectFleetSocket === 'function' ? options.connectFleetSocket : connectFleetSocket;
    const disconnect = openSocket({
        pusherKey: options.pusherKey || '',
        pusherHost: options.pusherHost || '',
        pusherPort: options.pusherPort || '6001',
        pollIntervalMs: 2500,
        onEvent(data) {
            const key = `booking_${data.cargo_booking_id || data.leg_id || 'live'}`;
            const ent = byKey.get(key);
            if (!ent) return;
            ent.lat = Number(data.latitude ?? ent.lat);
            ent.lng = Number(data.longitude ?? ent.lng);
            ent.heading = Number(data.heading_degrees ?? ent.heading);
            ent.speed = data.speed_knots ?? ent.speed;
            ent.carrier_name = data.carrier_name || ent.carrier_name;
            ent.status = data.status || ent.status;
            ent.mode = normalizeMode(data.transport_mode || ent.mode);
            ent.progress_pct = data.fraction !== undefined ? Math.round(Number(data.fraction) * 100) : ent.progress_pct;
            upsertMarker(ent);
        },
    });

    map.once('remove', () => disconnect?.());
    return map;
}

if (typeof window !== 'undefined') window.FastCargoFleetTelemetryMap = { init: initOperatorFleetMap };
