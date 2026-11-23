import maplibregl from 'maplibre-gl';
import { buildStandardPopup, createGlobeMap } from './globe-core.js';
import { createVehicleMarker, normalizeMode, smoothMoveMarker } from './vehicle-markers.js';
import { connectFleetSocket } from './telemetry-socket.js';
import { applyFocusTrail, MODE_COLORS, mountTrailLayers } from './route-animator.js';

const OVERVIEW_SRC = 'fc-fleet-overview-src';
const FOCUS_SRC = 'fc-fleet-focus-src';

function formatHeading(deg) {
    const sectors = ['N', 'NNE', 'NE', 'ENE', 'E', 'ESE', 'SE', 'SSE', 'S', 'SSW', 'SW', 'WSW', 'W', 'WNW', 'NW', 'NNW'];
    const h = ((Math.round(Number(deg) || 0) % 360) + 360) % 360;
    return `${String(h).padStart(3, '0')}\u00B0 ${sectors[Math.round(h / 22.5) % 16]}`;
}

export function initOperatorFleetMap(options = {}) {
    const mapEl = document.getElementById(options.mapElementId || 'fleetMap');
    if (!mapEl) return null;

    const entities = Array.isArray(options.entities) ? options.entities : [];
    const byKey = new Map(entities.map((e) => [e.key, e]));
    const map = createGlobeMap(mapEl, { center: [106.0, -1.0], zoom: 4.5, pitch: 22 });
    const bounds = new maplibregl.LngLatBounds();
    const markers = {};
    const focusHubMarkers = [];
    let layersReady = false;
    let activeFilter = 'ALL';
    let focusedKey = null;
    let lockFollow = false;

    const buildOverviewGeoJson = () => {
        const features = [];
        entities.forEach((ent) => {
            if (activeFilter !== 'ALL' && ent.mode !== activeFilter) return;
            if (focusedKey && ent.key === focusedKey) return;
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

    const renderCard = (ent) => {
        const card = document.getElementById('fleetTelemetryCard');
        if (!card || !ent) return;
        card.classList.remove('d-none');
        const setTxt = (id, v) => { const n = document.getElementById(id); if (n) n.textContent = v; };
        setTxt('ftCardTitle', ent.title || '—');
        setTxt('ftCardMode', ent.mode || 'SEA');
        setTxt('ftCardRoute', ent.route || '—');
        setTxt('ftCardSpeed', `${Number(ent.speed || 0).toFixed(1)}${ent.mode === 'TRUCK' ? ' km/h' : ' kts'}`);
        setTxt('ftCardHeading', formatHeading(ent.heading || 0));
        setTxt('ftCardCoords', `${Number(ent.lat).toFixed(4)}, ${Number(ent.lng).toFixed(4)}`);
        setTxt('ftCardProgress', `${Math.max(0, Math.min(100, Number(ent.progress_pct || 0)))}%`);
        const detailBtn = document.getElementById('ftOpenDetailBtn');
        if (detailBtn) detailBtn.href = ent.detail_url || '#';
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
            document.getElementById('fleetTelemetryCard')?.classList.add('d-none');
            syncSidebarSelection(false);
            syncOverviewAndFocus();
            return;
        }
        focusedKey = key;
        const ent = byKey.get(key);
        renderCard(ent);
        syncSidebarSelection(scrollSidebar);
        syncOverviewAndFocus();
        const fBounds = new maplibregl.LngLatBounds();
        (ent.detailed_geometry?.segments || []).forEach((s) => (s.coordinates || []).forEach((c) => fBounds.extend(c)));
        if (!fBounds.isEmpty()) map.fitBounds(fBounds, { padding: 56, maxZoom: 9, duration: 500 });
        else map.flyTo({ center: [Number(ent.lng), Number(ent.lat)], zoom: 6.8, pitch: 35, duration: 500 });
    };

    const upsertMarker = (key, lat, lng, mode, heading, title, subtitle) => {
        if (!Number.isFinite(Number(lat)) || !Number.isFinite(Number(lng))) return;
        const lngLat = [Number(lng), Number(lat)];
        if (markers[key]) {
            smoothMoveMarker(markers[key].marker, lngLat, Number(heading || 0), 850);
            markers[key].lngLat = lngLat;
            if (lockFollow && focusedKey === key) map.easeTo({ center: lngLat, duration: 250 });
            return;
        }
        const marker = createVehicleMarker(map, lngLat, mode || 'SEA', Number(heading || 0));
        marker.setPopup(new maplibregl.Popup({ offset: 14 }).setHTML(buildStandardPopup({ title: String(title || 'Fleet'), subtitle: String(subtitle || ''), meta: `Mode: ${mode}` })));
        marker.getElement()?.addEventListener('click', () => focusEntity(key, true));
        markers[key] = { marker, mode: normalizeMode(mode), lngLat };
    };

    entities.forEach((ent) => {
        bounds.extend([Number(ent.lng), Number(ent.lat)]);
        (ent.overview_geometry?.segments || []).forEach((s) => (s.coordinates || []).forEach((c) => bounds.extend(c)));
        upsertMarker(ent.key, ent.lat, ent.lng, ent.mode, ent.heading, ent.title, ent.subtitle || ent.route);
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
                b.className = `min-h-[40px] rounded-lg border px-3 text-xs font-semibold cursor-pointer transition ${on ? 'border-cyan-glow bg-cyan-glow/15 text-cyan-glow' : 'border-border-hairline bg-surface-2 text-ink-secondary'}`;
            });
            document.querySelectorAll('[data-fleet-item]').forEach((el) => el.classList.toggle('hidden', activeFilter !== 'ALL' && el.dataset.mode !== activeFilter));
            Object.values(markers).forEach((entry) => {
                const el = entry.marker.getElement?.();
                if (el) el.style.display = (activeFilter === 'ALL' || entry.mode === activeFilter) ? '' : 'none';
            });
            syncOverviewAndFocus();
        });
    });

    document.getElementById('ftLockFollowBtn')?.addEventListener('click', function () {
        lockFollow = !lockFollow;
        this.textContent = lockFollow ? 'Following' : 'Lock Follow';
        this.classList.toggle('is-active', lockFollow);
    });
    document.getElementById('ftExitFocusBtn')?.addEventListener('click', () => focusEntity(null));

    const openSocket = typeof options.connectFleetSocket === 'function' ? options.connectFleetSocket : connectFleetSocket;
    openSocket({
        pusherKey: options.pusherKey || '',
        pusherHost: options.pusherHost || '',
        pusherPort: options.pusherPort || '6001',
        statusBadgeEl: document.getElementById('fleetStreamStatusBadge'),
        pollIntervalMs: 2500,
        onEvent(data) {
            const key = `booking_${data.cargo_booking_id || data.leg_id || 'live'}`;
            const ent = byKey.get(key);
            if (ent) {
                ent.lat = Number(data.latitude ?? ent.lat);
                ent.lng = Number(data.longitude ?? ent.lng);
                ent.heading = Number(data.heading_degrees ?? ent.heading);
                ent.speed = Number(data.speed_knots ?? ent.speed);
                ent.mode = normalizeMode(data.transport_mode || ent.mode);
                ent.progress_pct = data.fraction !== undefined ? Math.round(Number(data.fraction) * 100) : ent.progress_pct;
                if (focusedKey === key) renderCard(ent);
            }
            upsertMarker(key, data.latitude, data.longitude, data.transport_mode || 'SEA', data.heading_degrees || 0, data.carrier_name || 'FastCargo', `${data.corridor || ''} · ${data.status || 'IN_TRANSIT'}`);
        },
    });

    window.addEventListener('resize', () => map.resize());
    return map;
}

if (typeof window !== 'undefined') window.FastCargoFleetTelemetryMap = { init: initOperatorFleetMap };
