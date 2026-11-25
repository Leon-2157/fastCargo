import { renderTrackingFocusStrip, setVisible } from './customer-tracking-strip.js';

function toLngLat(pt) {
    return [Number(pt[1]), Number(pt[0])];
}

export function initCustomerTrackingMap(config) {
    const core = window.FastCargoMapsCore;
    const icons = window.FastCargoVehicleIcons;
    const mapEl = document.getElementById('trackingMap');
    if (!core || !mapEl) return;

    const shipments = Array.isArray(config?.shipments) ? config.shipments : [];
    const labels = config?.labels || {};
    const maplibregl = core.maplibregl;
    const markersByBooking = {};
    const boundsByBooking = {};
    const popupUpdates = {};
    const allRoutesGeo = { type: 'FeatureCollection', features: [] };
    const allPinsGeo = { type: 'FeatureCollection', features: [] };
    const allBounds = new maplibregl.LngLatBounds();

    let selectedBookingId = null;
    let activeMode = 'ALL';
    let searchQuery = '';
    let layersReady = false;

    const visibleIds = () => shipments
        .filter((s) => (activeMode === 'ALL' || s.mode_key === activeMode)
            && (!searchQuery || `${s.tracking_number} ${s.route_label} ${s.latest_event}`.toLowerCase().includes(searchQuery)))
        .map((s) => String(s.id));

    const fitLngLatBounds = (bounds, maxZoom) => {
        if (!map || !bounds || bounds.isEmpty()) return;
        const sw = bounds.getSouthWest();
        const ne = bounds.getNorthEast();
        if (Math.abs(sw.lng - ne.lng) < 1e-4 && Math.abs(sw.lat - ne.lat) < 1e-4) {
            map.flyTo({ center: [sw.lng, sw.lat], zoom: Math.min(maxZoom || 9, 9), pitch: 0 });
        } else {
            map.fitBounds(bounds, { padding: 48, maxZoom: maxZoom || 10, duration: 550 });
        }
    };

    const map = core.createGlobeMap(mapEl, {
        center: [107.0, -1.5],
        zoom: 4.5,
        pitch: 0,
        onReset: () => fitLngLatBounds(selectedBookingId ? boundsByBooking[selectedBookingId] : allBounds, 11),
    });

    const applyMapFilter = () => {
        const allowed = selectedBookingId ? [String(selectedBookingId)] : visibleIds();
        const idExpr = allowed.length > 0 ? ['in', ['get', 'bookingId'], ['literal', allowed]] : ['==', ['get', 'bookingId'], '__none__'];

        Object.entries(markersByBooking).forEach(([bId, marker]) => {
            const visible = allowed.includes(String(bId));
            if (!visible && marker.getPopup()?.isOpen()) marker.togglePopup();
            marker.getElement()?.classList.toggle('d-none', !visible);
        });

        if (!layersReady) return;
        ['fc-trk-sea', 'fc-trk-air', 'fc-trk-truck', 'fc-trk-pins'].forEach((layerId) => {
            const mode = { 'fc-trk-sea': 'SEA', 'fc-trk-air': 'AIR', 'fc-trk-truck': 'TRUCK' }[layerId];
            const modeExpr = mode ? ['==', ['get', 'mode'], mode] : null;
            if (map.getLayer(layerId)) map.setFilter(layerId, modeExpr ? ['all', idExpr, modeExpr] : idExpr);
        });
    };

    const syncListFilters = () => {
        const allowed = new Set(visibleIds());
        document.querySelectorAll('[data-shipment-card]').forEach((card) => {
            setVisible(card, allowed.has(String(card.dataset.shipmentCard)));
        });
        document.querySelectorAll('[data-tracking-mode-filter]').forEach((btn) => {
            btn.setAttribute('aria-pressed', String(btn.dataset.trackingModeFilter === activeMode));
        });
        const emptyEl = document.querySelector('[data-tracking-empty]');
        if (emptyEl) setVisible(emptyEl, shipments.length > 0 && allowed.size === 0);
        if (selectedBookingId && !allowed.has(String(selectedBookingId))) showAllShipments();
        else applyMapFilter();
    };

    function showAllShipments() {
        selectedBookingId = null;
        document.querySelectorAll('[data-shipment-card]').forEach((card) => card.classList.remove('is-selected'));
        document.getElementById('btnShowAllShipments')?.classList.add('d-none');
        const banner = document.getElementById('focusedShipmentBanner');
        if (banner) banner.textContent = (labels.activeVehicles || ':count Active Vehicles').replace(':count', String(visibleIds().length));
        renderTrackingFocusStrip(null, labels);
        applyMapFilter();
        fitLngLatBounds(allBounds, 10);
    }

    window.selectShipment = (bookingId) => {
        const id = String(bookingId);
        if (selectedBookingId === id) {
            showAllShipments();
            return;
        }
        selectedBookingId = id;
        const activeItem = shipments.find((item) => String(item.id) === id);
        document.querySelectorAll('[data-shipment-card]').forEach((card) => {
            card.classList.toggle('is-selected', String(card.dataset.shipmentCard) === id);
        });
        document.getElementById('btnShowAllShipments')?.classList.remove('d-none');
        const banner = document.getElementById('focusedShipmentBanner');
        if (banner && activeItem) banner.textContent = `${labels.focusedPrefix || 'Focused'}: ${activeItem.tracking_number}`;
        renderTrackingFocusStrip(activeItem || null, labels);
        applyMapFilter();
        fitLngLatBounds(boundsByBooking[id], 11);
    };

    shipments.forEach((s) => {
        const id = String(s.id);
        const localBounds = new maplibregl.LngLatBounds();
        if (Array.isArray(s.segments) && s.segments.length > 0) {
            s.segments.forEach((seg) => {
                const coords = seg.coordinates || [];
                if (coords.length < 2) return;
                allRoutesGeo.features.push({
                    type: 'Feature',
                    properties: { bookingId: id, mode: icons ? icons.normalizeMode(seg.transport_mode) : 'SEA' },
                    geometry: { type: 'LineString', coordinates: coords },
                });
                coords.forEach((pt) => { localBounds.extend(pt); allBounds.extend(pt); });
            });
        } else if (s.origin && s.destination) {
            const origLl = toLngLat(s.origin);
            const curLl = toLngLat(s.current || s.origin);
            const destLl = toLngLat(s.destination);
            allRoutesGeo.features.push({
                type: 'Feature',
                properties: { bookingId: id, mode: icons ? icons.normalizeMode(s.transport_mode) : 'SEA' },
                geometry: { type: 'LineString', coordinates: [origLl, curLl, destLl] },
            });
            localBounds.extend(origLl).extend(destLl);
            allBounds.extend(origLl).extend(destLl);
        }

        if (s.origin) allPinsGeo.features.push({ type: 'Feature', properties: { bookingId: id, fill: '#10B981' }, geometry: { type: 'Point', coordinates: toLngLat(s.origin) } });
        if (s.destination) allPinsGeo.features.push({ type: 'Feature', properties: { bookingId: id, fill: '#F43F5E' }, geometry: { type: 'Point', coordinates: toLngLat(s.destination) } });

        const posLl = toLngLat(s.current || s.origin || [-6.105, 106.8847]);
        localBounds.extend(posLl);
        allBounds.extend(posLl);
        boundsByBooking[id] = localBounds;

        const marker = icons.createVehicleMarker(map, posLl, s.transport_mode || 'SEA', s.heading || 0);
        popupUpdates[id] = icons.bindVehiclePopup(marker, { ...s, route: s.route_label, latitude: posLl[1], longitude: posLl[0] });
        marker.getElement().addEventListener('click', () => { if (selectedBookingId !== id) window.selectShipment(id); });
        markersByBooking[id] = marker;
    });

    map.on('load', () => {
        map.addSource('fc-trk-routes', { type: 'geojson', data: allRoutesGeo });
        map.addSource('fc-trk-pins', { type: 'geojson', data: allPinsGeo });
        map.addLayer({ id: 'fc-trk-sea', type: 'line', source: 'fc-trk-routes', filter: ['==', ['get', 'mode'], 'SEA'], paint: { 'line-color': '#38BDF8', 'line-width': 3, 'line-opacity': 0.9 } });
        map.addLayer({ id: 'fc-trk-air', type: 'line', source: 'fc-trk-routes', filter: ['==', ['get', 'mode'], 'AIR'], paint: { 'line-color': '#818CF8', 'line-width': 3, 'line-opacity': 0.9, 'line-dasharray': [2, 3] } });
        map.addLayer({ id: 'fc-trk-truck', type: 'line', source: 'fc-trk-routes', filter: ['==', ['get', 'mode'], 'TRUCK'], paint: { 'line-color': '#F59E0B', 'line-width': 3, 'line-opacity': 0.9, 'line-dasharray': [4, 3] } });
        map.addLayer({ id: 'fc-trk-pins', type: 'circle', source: 'fc-trk-pins', paint: { 'circle-radius': 5, 'circle-color': ['get', 'fill'], 'circle-stroke-width': 1.5, 'circle-stroke-color': '#F8FAFC' } });
        layersReady = true;
        map.resize();
        applyMapFilter();
        fitLngLatBounds(allBounds, 10);
    });

    if (typeof ResizeObserver !== 'undefined') new ResizeObserver(() => map.resize()).observe(mapEl);

    document.getElementById('btnShowAllShipments')?.addEventListener('click', showAllShipments);
    document.querySelector('[data-strip-show-all]')?.addEventListener('click', showAllShipments);
    document.querySelectorAll('[data-tracking-mode-filter]').forEach((btn) => {
        btn.addEventListener('click', () => { activeMode = btn.dataset.trackingModeFilter || 'ALL'; syncListFilters(); });
    });
    document.querySelectorAll('[data-milestone-focus]').forEach((btn) => {
        btn.addEventListener('click', () => window.selectShipment(btn.dataset.milestoneFocus));
    });
    const searchInput = document.querySelector('[data-tracking-search]');
    searchInput?.addEventListener('input', () => { searchQuery = searchInput.value.trim().toLowerCase(); syncListFilters(); });
    document.querySelector('[data-tracking-reset]')?.addEventListener('click', () => {
        activeMode = 'ALL';
        searchQuery = '';
        if (searchInput) searchInput.value = '';
        syncListFilters();
    });
    window.addEventListener('resize', () => map.resize());

    async function pollTelemetry() {
        if (!config?.pollUrl) return;
        try {
            const resp = await fetch(config.pollUrl, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (!resp.ok) return;
            const payload = await resp.json();
            (payload?.layers?.active?.items || []).forEach((item) => {
                const bId = String(item.id || '');
                const marker = markersByBooking[bId];
                if (marker && icons && Number.isFinite(Number(item.lat)) && Number.isFinite(Number(item.lng))) {
                    icons.smoothMoveMarker(marker, [Number(item.lng), Number(item.lat)], Number(item.heading || 0), 850);
                }
                popupUpdates[bId]?.(item);
                const statusEl = document.querySelector(`[data-list-status="${bId}"]`);
                if (statusEl && item.status) statusEl.textContent = String(item.status).replace(/_/g, ' ');
            });
        } catch {}
    }

    if (icons && config?.socket) {
        icons.connectFleetSocket({
            ...config.socket,
            pollFn: pollTelemetry,
            pollIntervalMs: 2500,
            onEvent: (data) => {
                const bId = String(data.cargo_booking_id || '');
                const marker = markersByBooking[bId];
                if (!marker || !Number.isFinite(Number(data.latitude)) || !Number.isFinite(Number(data.longitude))) return;
                popupUpdates[bId]?.(data);
                icons.smoothMoveMarker(marker, [Number(data.longitude), Number(data.latitude)], Number(data.heading_degrees || 0), 850);
            },
        });
    }
}
