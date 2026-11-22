import maplibregl from 'maplibre-gl';
import { MARKER_STYLES, buildLegendItems, buildStandardPopup, createGeoJsonCircle, createGlobeMap, escapeHtml } from './globe-core.js';
import { createVehicleMarker, normalizeMode, smoothMoveMarker } from './vehicle-markers.js';
import { connectFleetSocket } from './telemetry-socket.js';

const controllers = {};
let globalBindingsAdded = false;
const fc = (features = []) => ({ type: 'FeatureCollection', features });
const nodeFeat = (id, coordinates, radius, fill, opacity, popupHtml) => ({ type: 'Feature', properties: { id, radius, fill, opacity, popupHtml }, geometry: { type: 'Point', coordinates } });

export function renderHubAnchor(hubAnchor, scene, bounds) {
    if (!hubAnchor || !Number.isFinite(Number(hubAnchor.lat)) || !Number.isFinite(Number(hubAnchor.lng))) return;
    const lngLat = [Number(hubAnchor.lng), Number(hubAnchor.lat)];
    bounds.extend(lngLat);
    if (Number(hubAnchor.radius_km) > 0) {
        const poly = createGeoJsonCircle(lngLat, Number(hubAnchor.radius_km), 64);
        poly.properties = { fill: '#38BDF8', fillOpacity: 0.08, stroke: '#38BDF8', strokeOpacity: 0.55 };
        scene.circles.push(poly);
    }
    const popupHtml = `<div class="fc-map-popup" style="min-width:190px;"><div style="font-weight:700;color:#F8FAFC;">${escapeHtml(hubAnchor.name)}</div><div style="font-size:12px;color:#94A3B8;">${escapeHtml(hubAnchor.id)} &middot; ${escapeHtml(hubAnchor.city)}</div><div style="margin-top:6px;"><span class="fc-badge fc-badge-cyan">Assigned Station Hub</span></div></div>`;
    scene.nodes.push(nodeFeat(`anchor:${hubAnchor.id || 'hub'}`, lngLat, MARKER_STYLES.hub_anchor.radius, MARKER_STYLES.hub_anchor.fill, 1, popupHtml));
}

export function renderNetworkItem(item, scene, bounds, state, focusCountry) {
    const [lat, lng] = [Number(item?.lat), Number(item?.lng)];
    if (!Number.isFinite(lat) || !Number.isFinite(lng)) return null;
    const lngLat = [lng, lat];
    const isForeign = Boolean(focusCountry && item.country_code && String(item.country_code).toUpperCase() !== String(focusCountry).toUpperCase());
    if (!isForeign) bounds.extend(lngLat);

    const style = MARKER_STYLES[item.marker_type] || MARKER_STYLES.hub_anchor;
    if (item.kind === 'hub' && Number(item.radius_km) > 0 && item.marker_type !== 'inactive_hub') {
        const circle = createGeoJsonCircle(lngLat, Number(item.radius_km), 64);
        circle.properties = { fill: style.fill, fillOpacity: isForeign ? 0.02 : 0.08, stroke: style.fill, strokeOpacity: isForeign ? 0.25 : 0.65 };
        scene.circles.push(circle);
    }
    const popupHtml = buildStandardPopup(item);
    scene.nodes.push(nodeFeat(String(item.id), lngLat, style.radius, style.fill, isForeign ? 0.4 : 1, popupHtml));
    return (state.markersById[String(item.id)] = { lngLat, popupHtml, marker: null });
}

export function renderTrackingItem(item, scene, bounds, state, focusCountry, map) {
    const [lat, lng] = [Number(item?.lat), Number(item?.lng)];
    if (!Number.isFinite(lat) || !Number.isFinite(lng)) return null;
    const lngLat = [lng, lat];
    bounds.extend(lngLat);
    const isDimmed = Boolean(focusCountry && item.country_code && String(item.country_code).toUpperCase() !== String(focusCountry).toUpperCase());

    if (item.origin && item.destination) {
        const orig = [Number(item.origin.lng), Number(item.origin.lat)];
        const dest = [Number(item.destination.lng), Number(item.destination.lat)];
        bounds.extend(orig).extend(dest);
        scene.routes.push({ type: 'Feature', properties: { color: item.marker_type === 'manifest' ? '#38BDF8' : '#818CF8', opacity: isDimmed ? 0.35 : 0.82 }, geometry: { type: 'LineString', coordinates: [orig, lngLat, dest] } });
        scene.nodes.push(
            nodeFeat(`orig:${item.id}`, orig, 4, '#10B981', isDimmed ? 0.45 : 0.95, `<strong>Origin:</strong> ${escapeHtml(item.origin.id)}`),
            nodeFeat(`dest:${item.id}`, dest, 4, '#F43F5E', isDimmed ? 0.45 : 0.95, `<strong>Dest:</strong> ${escapeHtml(item.destination.id)}`),
        );
    }

    const popupHtml = buildStandardPopup(item);
    if (map && (item.is_moving || (item.marker_type === 'manifest' && item.transport_mode))) {
        const marker = createVehicleMarker(map, lngLat, item.transport_mode || 'SEA', item.heading || 0);
        marker.setPopup(new maplibregl.Popup({ offset: 14 }).setHTML(popupHtml));
        scene.markers.push(marker);
        return (state.markersById[String(item.id)] = { lngLat, popupHtml, marker });
    }
    const style = MARKER_STYLES[item.marker_type] || MARKER_STYLES.cargo;
    scene.nodes.push(nodeFeat(String(item.id), lngLat, style.radius, style.fill, isDimmed ? 0.45 : 1, popupHtml));
    return (state.markersById[String(item.id)] = { lngLat, popupHtml, marker: null });
}

function subscribeFleetTelemetry(map, state, updatedAtEl, root, refreshSilently) {
    if (!map || state.echoSubscribed) return;
    state.echoSubscribed = true;
    state.liveFleetMarkers = state.liveFleetMarkers || {};

    const onEvent = (data) => {
        if (!data || !Number.isFinite(Number(data.latitude)) || !Number.isFinite(Number(data.longitude))) return;
        const lngLat = [Number(data.longitude), Number(data.latitude)];
        const mode = normalizeMode(data.transport_mode);
        const heading = Number(data.heading_degrees || 0);
        const key = `fleet_${data.leg_id || data.manifest_id || data.cargo_booking_id || data.device_id || 'live'}`;
        if (state.liveFleetMarkers[key]) {
            smoothMoveMarker(state.liveFleetMarkers[key], lngLat, heading, 850);
        } else {
            const m = createVehicleMarker(map, lngLat, mode, heading);
            m.setPopup(new maplibregl.Popup({ offset: 14 }).setHTML(`<strong>${escapeHtml(data.carrier_name || `FastCargo ${mode}`)}</strong><br>${escapeHtml(data.corridor || '')}<br>Mode: ${escapeHtml(mode)} &bull; Status: ${escapeHtml(data.status || 'IN_TRANSIT')}`));
            state.liveFleetMarkers[key] = m;
        }
        const tracked = data.cargo_booking_id ? state.markersById[String(data.cargo_booking_id)] : null;
        if (tracked) {
            tracked.lngLat = lngLat;
            if (tracked.marker) smoothMoveMarker(tracked.marker, lngLat, heading, 850);
        }
        if (updatedAtEl) updatedAtEl.textContent = ` · Live GPS (${mode}): ${data.corridor || data.carrier_name || 'Transit'}`;
    };

    connectFleetSocket({
        pusherKey: root?.dataset?.pusherKey || '',
        pusherHost: root?.dataset?.pusherHost || '',
        pusherPort: root?.dataset?.pusherPort || '6001',
        statusBadgeEl: root?.querySelector('[data-telemetry-status-badge]') || null,
        pollFn: typeof refreshSilently === 'function' ? refreshSilently : null,
        pollIntervalMs: 2500,
        onEvent,
        onStatus: (connected) => { state.wsConnected = Boolean(connected); },
    });
    if (typeof refreshSilently === 'function' && root?.dataset?.refreshUrl) {
        setInterval(() => { if (document.visibilityState !== 'hidden') refreshSilently(); }, 2500);
    }
}

export function initCockpitMap(root) {
    const mapId = root?.dataset?.cockpitMapRoot;
    if (!mapId) return null;
    if (root.dataset.fcCockpitInit === '1' && controllers[mapId]) return controllers[mapId];

    const payloadNode = document.getElementById(`${mapId}-initial-payload`);
    const mapCanvas = document.getElementById(mapId);
    if (!payloadNode || !mapCanvas) return null;
    root.dataset.fcCockpitInit = '1';

    const reducedMotion = Boolean(window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches);
    const state = { payload: JSON.parse(payloadNode.textContent || '{}'), activeLayer: null, markersById: {}, activeMarkers: [] };
    state.activeLayer = state.payload.default_layer || Object.keys(state.payload.layers || {})[0] || 'cargo';

    const center = state.payload.country_center || { lat: -1.5, lng: 107.0, zoom: 5 };
    const map = createGlobeMap(mapCanvas, {
        center: [Number(center.lng), Number(center.lat)],
        zoom: Number(center.zoom || 5),
        pitch: 18,
        scrollZoom: false,
        tileNotice: root.querySelector('[data-tile-fallback]'),
    });

    const q = (sel) => root.querySelector(sel);
    const [loadingEl, emptyEl, errorEl, errorTextEl] = [q('[data-map-loading]'), q('[data-map-empty]'), q('[data-map-error]'), q('[data-map-error-text]')];
    const [descEl, mappedEl, unmappedEl, updatedAtEl, legendEl] = [q('[data-map-description]'), q('[data-map-mapped-summary]'), q('[data-map-unmapped-summary]'), q('[data-map-updated-at]'), q('[data-map-legend]')];

    let layersReady = false;
    let pendingScene = { circles: [], routes: [], nodes: [], markers: [] };
    let activePopup = null;

    const applyScene = (scene) => {
        pendingScene = scene;
        if (!layersReady) return;
        ['circles', 'routes', 'nodes'].forEach((k) => map.getSource(`fc-cockpit-${k}`)?.setData(fc(scene[k])));
    };

    const updateCounts = () => {
        Object.entries(state.payload.layers || {}).forEach(([key, layer]) => {
            const badge = q(`[data-layer-count="${key}"]`);
            if (badge) badge.textContent = String((layer.items || []).length);
        });
    };

    const renderLayer = (layerKey, shouldFitBounds) => {
        const layer = state.payload.layers?.[layerKey];
        if (!layer) return;
        state.activeLayer = layerKey;
        state.markersById = {};
        state.activeMarkers.forEach((m) => m.remove());
        state.activeMarkers = [];
        activePopup?.remove();

        root.querySelectorAll('[data-layer-switch]').forEach((btn) => {
            const active = btn.dataset.layerSwitch === layerKey;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-pressed', String(active));
        });

        const items = layer.items || [];
        const hubAnchor = state.payload.hub_anchor || null;
        const focusCountry = state.payload.focus_country || state.payload.selected_country || null;
        const unmapped = Number(layer.unmapped_count || 0);

        if (descEl) descEl.textContent = layer.description || '';
        if (mappedEl) mappedEl.textContent = `${items.length} mapped`;
        if (unmappedEl) unmappedEl.textContent = unmapped > 0 ? ` · ${unmapped} without coordinates` : '';
        if (updatedAtEl && state.payload.generated_at) updatedAtEl.textContent = ` · Updated ${state.payload.generated_at}`;
        if (legendEl) legendEl.innerHTML = buildLegendItems(layerKey, items, hubAnchor);
        emptyEl?.classList.toggle('d-none', items.length > 0);

        const scene = { circles: [], routes: [], nodes: [], markers: [] };
        const bounds = new maplibregl.LngLatBounds();
        if (hubAnchor) renderHubAnchor(hubAnchor, scene, bounds);
        items.forEach((item) => {
            if (['country_operator', 'hub', 'ops'].includes(item.kind)) renderNetworkItem(item, scene, bounds, state, focusCountry);
            else renderTrackingItem(item, scene, bounds, state, focusCountry, map);
        });
        state.activeMarkers = scene.markers;
        applyScene(scene);

        if (!shouldFitBounds) return;
        if (!bounds.isEmpty()) {
            const [sw, ne] = [bounds.getSouthWest(), bounds.getNorthEast()];
            if (Math.abs(sw.lng - ne.lng) < 1e-4 && Math.abs(sw.lat - ne.lat) < 1e-4) map.flyTo({ center: [sw.lng, sw.lat], zoom: 9, pitch: 28, essential: !reducedMotion });
            else map.fitBounds(bounds, { padding: 48, maxZoom: 10, duration: reducedMotion ? 0 : 550 });
        } else {
            const fb = state.payload.country_center || { lat: -1.5, lng: 107.0, zoom: 5 };
            map.jumpTo({ center: [Number(fb.lng), Number(fb.lat)], zoom: Number(fb.zoom || 5), pitch: 18 });
        }
    };

    const refreshData = async (shouldFitBounds = true) => {
        const url = root.dataset.refreshUrl;
        if (!url) return;
        if (shouldFitBounds) loadingEl?.classList.remove('d-none');
        errorEl?.classList.add('d-none');
        try {
            const resp = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
            const nextPayload = await resp.json();
            if (!nextPayload?.layers) throw new Error('Malformed map payload');
            state.payload = nextPayload;
            updateCounts();
            renderLayer(state.activeLayer, shouldFitBounds);
        } catch (err) {
            if (shouldFitBounds && errorTextEl) errorTextEl.textContent = `Failed to refresh map telemetry (${err?.message || 'network error'}).`;
            if (shouldFitBounds) errorEl?.classList.remove('d-none');
        } finally { loadingEl?.classList.add('d-none'); }
    };

    map.on('load', () => {
        ['fc-cockpit-circles', 'fc-cockpit-routes', 'fc-cockpit-nodes'].forEach((id) => map.addSource(id, { type: 'geojson', data: fc() }));
        [
            { id: 'fc-cockpit-circles-fill', type: 'fill', source: 'fc-cockpit-circles', paint: { 'fill-color': ['get', 'fill'], 'fill-opacity': ['get', 'fillOpacity'] } },
            { id: 'fc-cockpit-circles-line', type: 'line', source: 'fc-cockpit-circles', paint: { 'line-color': ['get', 'stroke'], 'line-width': 1.4, 'line-opacity': ['get', 'strokeOpacity'], 'line-dasharray': [4, 4] } },
            { id: 'fc-cockpit-routes-line', type: 'line', source: 'fc-cockpit-routes', paint: { 'line-color': ['get', 'color'], 'line-width': 2.5, 'line-opacity': ['get', 'opacity'], 'line-dasharray': [5, 5] } },
            { id: 'fc-cockpit-nodes-circle', type: 'circle', source: 'fc-cockpit-nodes', paint: { 'circle-radius': ['get', 'radius'], 'circle-color': ['get', 'fill'], 'circle-opacity': ['get', 'opacity'], 'circle-stroke-width': 2, 'circle-stroke-color': '#F8FAFC' } },
        ].forEach((layerDef) => map.addLayer(layerDef));
        map.on('click', 'fc-cockpit-nodes-circle', (ev) => {
            const feat = ev.features?.[0];
            if (!feat) return;
            activePopup?.remove();
            activePopup = new maplibregl.Popup({ offset: 12 }).setLngLat(feat.geometry.coordinates).setHTML(feat.properties.popupHtml).addTo(map);
        });
        map.on('mouseenter', 'fc-cockpit-nodes-circle', () => { map.getCanvas().style.cursor = 'pointer'; });
        map.on('mouseleave', 'fc-cockpit-nodes-circle', () => { map.getCanvas().style.cursor = ''; });
        layersReady = true;
        applyScene(pendingScene);
    });

    root.querySelectorAll('[data-layer-switch]').forEach((btn) => btn.addEventListener('click', () => renderLayer(btn.dataset.layerSwitch, true)));
    q('[data-map-refresh]')?.addEventListener('click', () => refreshData(true));
    q('[data-map-retry]')?.addEventListener('click', () => refreshData(true));

    const controller = {
        map,
        focusItem(preferredLayer, itemId) {
            const targetKey = String(itemId);
            const layers = state.payload.layers || {};
            if (preferredLayer && layers[preferredLayer] && state.activeLayer !== preferredLayer) renderLayer(preferredLayer, false);
            let entry = state.markersById[targetKey];
            if (!entry) {
                for (const key of Object.keys(layers)) {
                    if ((layers[key].items || []).some((it) => String(it.id) === targetKey)) { renderLayer(key, false); entry = state.markersById[targetKey]; break; }
                }
            }
            if (!entry) return false;
            map.flyTo({ center: entry.lngLat, zoom: Math.max(map.getZoom(), 7.5), pitch: 38, essential: !reducedMotion });
            activePopup?.remove();
            if (entry.marker) { if (!entry.marker.getPopup()?.isOpen()) entry.marker.togglePopup(); }
            else activePopup = new maplibregl.Popup({ offset: 12 }).setLngLat(entry.lngLat).setHTML(entry.popupHtml).addTo(map);
            mapCanvas.scrollIntoView({ behavior: reducedMotion ? 'auto' : 'smooth', block: 'nearest' });
            return true;
        },
        invalidateSize: () => map.resize(),
        refresh: refreshData,
    };

    controllers[mapId] = controller;
    window.FastCargoCockpitMaps[mapId] = controller;
    updateCounts();
    renderLayer(state.activeLayer, true);
    if (['single_hub', 'customer_tracking', 'routes_cargo', 'country_routes'].includes(state.payload.mode)) subscribeFleetTelemetry(map, state, updatedAtEl, root, () => refreshData(false));
    setTimeout(() => map.resize(), 150);
    window.addEventListener('resize', () => map.resize());
    return controller;
}

export function initCockpitMaps(scope = document) {
    const rootScope = scope && typeof scope.querySelectorAll === 'function' ? scope : document;
    rootScope.querySelectorAll('[data-cockpit-map-root]').forEach(initCockpitMap);
    if (!globalBindingsAdded) {
        globalBindingsAdded = true;
        document.addEventListener('click', (ev) => {
            const trigger = ev.target.closest('[data-cockpit-focus-map]');
            if (trigger) controllers[trigger.dataset.cockpitFocusMap]?.focusItem(trigger.dataset.cockpitLayer || '', trigger.dataset.cockpitItemId || '');
            if (ev.target.closest('#sidebarToggle, #sidebarToggleTop')) setTimeout(() => Object.values(controllers).forEach((c) => c.invalidateSize()), 250);
        });
    }
    return controllers;
}

window.FastCargoCockpitMaps = Object.assign(window.FastCargoCockpitMaps || {}, { initAll: initCockpitMaps, init: initCockpitMap });
window.FastCargoNetworkMap = { renderHubAnchor, renderNetworkItem, renderItem: renderNetworkItem };
window.FastCargoTrackingMap = { renderItem: renderTrackingItem, renderTrackingItem, subscribeFleetTelemetry };
