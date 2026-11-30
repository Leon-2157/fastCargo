import maplibregl from 'maplibre-gl';
import { buildLegendItems, createGlobeMap, setMapResetAction } from './globe-core.js';
import { renderHubAnchor, renderNetworkItem, renderTrackingItem, subscribeFleetTelemetry, renderDepartureWeather, departureWeatherLegend } from './cockpit-scene.js';
export { renderHubAnchor, renderNetworkItem, renderTrackingItem };
import { applyFocusTrail, mountTrailLayers } from './route-animator.js';
import { t, translateStatus } from '../ui/i18n.js';

const controllers = {};
let globalBindingsAdded = false;
const fc = (features = []) => ({ type: 'FeatureCollection', features });
function bindShipmentList() {
    const list = document.querySelector('[data-admin-map-shipments]');
    const template = document.querySelector('[data-admin-shipment-row]');
    const count = document.querySelector('[data-admin-shipment-count]');
    if (!list || !template) return () => {};
    let signature;

    return (layerKey, rows) => {
        const nextSignature = JSON.stringify([layerKey, rows.map((row) => [
            row.id, row.title, row.status, row.meta, row.pending_tickets, row.lat !== null,
        ])]);
        if (signature === nextSignature) return;
        signature = nextSignature;
        if (count) count.textContent = String(rows.length);

        const fragment = document.createDocumentFragment();
        if (!rows.length) {
            const empty = document.createElement('p');
            empty.className = 'px-4 py-3 text-xs text-slate-300';
            empty.textContent = list.dataset.listEmpty;
            fragment.append(empty);
        }
        for (const row of rows) {
            const item = template.content.firstElementChild.cloneNode(true);
            const find = (selector) => item.querySelector(selector);
            item.dataset.waybill = row.id;
            const link = find('[data-waybill-link]');
            link.textContent = row.title;
            link.href = row.detail_url;
            find('[data-waybill-status]').textContent = translateStatus(row.status);
            find('[data-waybill-route]').textContent = row.meta;
            const actions = find('[data-waybill-action]');
            actions.hidden = !row.pending_tickets;
            actions.textContent = `${list.dataset.actionNeeded} · ${row.pending_tickets}`;
            const missing = row.lat === null;
            const location = find('[data-waybill-location]');
            location.hidden = !missing;
            location.textContent = list.dataset.positionMissing;

            const button = find('[data-waybill-track-pin]');
            const detail = find('[data-waybill-track-detail]');
            if (missing) {
                button.remove();
                detail.href = row.detail_url;
            } else {
                detail.remove();
                button.dataset.cockpitLayer = layerKey;
                button.dataset.cockpitItemId = row.id;
            }
            fragment.append(item);
        }
        list.replaceChildren(fragment);
    };
}

export function initCockpitMap(root) {
    const mapId = root?.dataset?.cockpitMapRoot;
    if (!mapId || (root.dataset.fcCockpitInit === '1' && controllers[mapId])) return controllers[mapId] || null;
    const [payloadNode, mapCanvas] = [document.getElementById(`${mapId}-initial-payload`), document.getElementById(mapId)];
    if (!payloadNode || !mapCanvas) return null;
    root.dataset.fcCockpitInit = '1';

    const reducedMotion = Boolean(window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches);
    const state = { payload: JSON.parse(payloadNode.textContent || '{}'), activeLayer: null, markersById: {}, activeMarkers: [], focusHubMarkers: [], focusedBookingId: null, lockFollow: false };
    const directFocus = state.payload.role === 'customer';
    const shipmentCockpit = state.payload.mode === 'admin_shipments';
    const renderShipmentList = shipmentCockpit ? bindShipmentList() : () => {};
    let requestVersion = 0;
    let pendingRequests = 0;
    state.activeLayer = state.payload.default_layer || Object.keys(state.payload.layers || {})[0] || 'cargo';

    const center = state.payload.country_center || { lat: -1.5, lng: 107.0, zoom: 5 };
    const map = createGlobeMap(mapCanvas, { center: [Number(center.lng), Number(center.lat)], zoom: Number(center.zoom || 5), pitch: 0, scrollZoom: false, tileNotice: root.querySelector('[data-tile-fallback]') });
    const q = (sel) => root.querySelector(sel);
    const [loadingEl, emptyEl, errorEl, errorTextEl] = [q('[data-map-loading]'), q('[data-map-empty]'), q('[data-map-error]'), q('[data-map-error-text]')];
    const [descEl, mappedEl, unmappedEl, updatedAtEl, legendEl, focusPillEl, focusLabelEl] = [q('[data-map-description]'), q('[data-map-mapped-summary]'), q('[data-map-unmapped-summary]'), q('[data-map-updated-at]'), q('[data-map-legend]'), q('[data-map-focus-pill]'), q('[data-map-focus-label]')];
    const lockBtn = q('[data-map-lock-follow]');

    const weatherToggle = q('[data-map-weather]');
    const weatherMarkers = [];
    let weatherVisible = true;
    let weatherSignature;
    const renderWeather = () => {
        const hubs = weatherVisible ? state.payload.departure_weather || [] : [];
        const next = JSON.stringify(hubs);
        if (next !== weatherSignature) {
            weatherSignature = next;
            renderDepartureWeather(map, hubs, weatherMarkers);
        }
        if (legendEl && hubs.length) legendEl.insertAdjacentHTML('beforeend', departureWeatherLegend(hubs));
    };
    weatherToggle?.addEventListener('click', () => {
        weatherVisible = !weatherVisible;
        weatherToggle.setAttribute('aria-pressed', String(weatherVisible));
        const layer = state.payload.layers[state.activeLayer];
        if (legendEl) legendEl.innerHTML = buildLegendItems(state.activeLayer, layer.items, state.payload.hub_anchor);
        renderWeather();
    });
    map.once('remove', () => weatherMarkers.forEach((marker) => marker.remove()));

    let layersReady = false;
    let pendingScene = { circles: [], routes: [], nodes: [], markers: [] };
    let activePopup = null;
    let activePopupItemId = null;
    let restoringPopup = false;
    let lastBounds = new maplibregl.LngLatBounds();

    const openNodePopup = (id, lngLat, html) => {
        restoringPopup = true;
        activePopup?.remove();
        restoringPopup = false;
        activePopupItemId = id ? String(id) : null;
        const popup = new maplibregl.Popup({ offset: 12 }).setLngLat(lngLat).setHTML(html).addTo(map);
        popup.on('close', () => {
            if (!restoringPopup && activePopup === popup) {
                activePopupItemId = null;
                activePopup = null;
            }
        });
        activePopup = popup;
    };

    const syncLockButton = () => {
        if (!lockBtn) return;
        lockBtn.classList.toggle('is-active', state.lockFollow);
        lockBtn.setAttribute('aria-pressed', String(state.lockFollow));
    };

    const getTargetBounds = () => {
        const focusBounds = new maplibregl.LngLatBounds();
        (state.payload.focused_booking?.geometry?.full_coordinates || []).forEach((c) => {
            if (Array.isArray(c) && c.length >= 2) focusBounds.extend(c);
        });
        if (!focusBounds.isEmpty()) return focusBounds;
        if (state.focusedBookingId && state.markersById[state.focusedBookingId]) {
            const entry = state.markersById[state.focusedBookingId];
            const segs = entry.item?.route_geometry?.segments;
            if (Array.isArray(segs) && segs.length > 0) {
                segs.forEach((s) => (s.coordinates || []).forEach((c) => {
                    if (Array.isArray(c) && c.length >= 2) focusBounds.extend(c);
                }));
            } else {
                if (entry.item?.origin) focusBounds.extend([Number(entry.item.origin.lng), Number(entry.item.origin.lat)]);
                if (entry.lngLat) focusBounds.extend(entry.lngLat);
                if (entry.item?.destination) focusBounds.extend([Number(entry.item.destination.lng), Number(entry.item.destination.lat)]);
            }
            if (!focusBounds.isEmpty()) return focusBounds;
        }
        return lastBounds;
    };

    const findFollowEntry = () => {
        if (state.focusedBookingId && state.markersById[state.focusedBookingId]) {
            return { id: state.focusedBookingId, entry: state.markersById[state.focusedBookingId] };
        }
        const entries = Object.entries(state.markersById);
        if (!entries.length) return null;
        const moving = entries.find(([, e]) => Boolean(e?.item?.is_moving));
        if (moving) return { id: moving[0], entry: moving[1] };
        const cargoOrManifest = entries.find(([, e]) => ['cargo', 'manifest'].includes(e?.item?.kind) || e?.item?.marker_type === 'manifest');
        if (cargoOrManifest) return { id: cargoOrManifest[0], entry: cargoOrManifest[1] };
        return { id: entries[0][0], entry: entries[0][1] };
    };

    const centerOnFollowTarget = (duration = 350) => {
        const target = findFollowEntry();
        if (!target?.entry?.lngLat) return false;
        map.easeTo({
            center: target.entry.lngLat,
            zoom: Math.max(map.getZoom(), 7.5),
            pitch: 0,
            duration: reducedMotion ? 0 : duration,
        });
        return true;
    };

    const applyScene = (scene) => {
        pendingScene = scene;
        if (!layersReady) return;
        ['circles', 'routes', 'nodes'].forEach((k) => map.getSource(`fc-cockpit-${k}`)?.setData(fc(scene[k])));
        applyFocusTrail(map, 'fc-cockpit-focus-trail', state.payload.focused_booking, state.focusHubMarkers);
    };

    const updateCounts = () => Object.entries(state.payload.layers || {}).forEach(([k, l]) => { const b = q(`[data-layer-count="${k}"]`); if (b) b.textContent = String((l.rows || l.items || []).length); });

    state.notifyUpdate = () => document.dispatchEvent(new CustomEvent('fastcargo:cockpit-updated', {
        detail: { mapId, payload: state.payload, layer: state.activeLayer },
    }));

    const renderLayer = (layerKey, shouldFitBounds) => {
        const layer = state.payload.layers?.[layerKey];
        if (!layer) return;
        const switched = state.activeLayer !== layerKey;
        state.activeLayer = layerKey;
        if (((shipmentCockpit && switched) || (!shipmentCockpit && layerKey !== 'cargo' && !directFocus))
            && (state.focusedBookingId || state.payload.focused_booking)) {
            state.focusedBookingId = null;
            state.payload.focused_booking = null;
            state.lockFollow = false;
            syncLockButton();
            syncFocusedRow(null);
        }
        let openPopupId = state.pendingOpenPopupId || activePopupItemId || null;
        state.pendingOpenPopupId = null;
        if (!openPopupId) {
            for (const [id, entry] of Object.entries(state.markersById)) {
                if (entry?.marker?.getPopup?.()?.isOpen?.()) {
                    openPopupId = id;
                    break;
                }
            }
        }
        restoringPopup = true;
        state.markersById = {};
        state.activeMarkers.splice(0).forEach((m) => m.remove());
        Object.values(state.liveFleetMarkers || {}).forEach((m) => m.remove());
        state.liveFleetMarkers = {};
        activePopup?.remove();
        activePopup = null;
        restoringPopup = false;
        root.querySelectorAll('[data-layer-switch]').forEach((btn) => { const a = btn.dataset.layerSwitch === layerKey; btn.classList.toggle('is-active', a); btn.setAttribute('aria-pressed', String(a)); });

        const items = layer.items || [];
        if (shipmentCockpit) {
            renderShipmentList(layerKey, layer.rows || []);
            if (switched || (state.focusedBookingId && !items.some((item) => item.id === state.focusedBookingId))) {
                state.focusedBookingId = null;
                state.payload.focused_booking = null;
                openPopupId = null;
            }
            syncFocusedRow(state.focusedBookingId);
        }
        const hubAnchor = state.payload.hub_anchor || null;
        const focusCountry = state.payload.focus_country || state.payload.selected_country || null;
        if (descEl) descEl.textContent = layer.description || '';
        if (mappedEl) mappedEl.textContent = t('maps.cockpit.mapped_count', ':count mapped', { count: items.length });
        if (unmappedEl) unmappedEl.textContent = Number(layer.unmapped_count || 0) > 0 ? t('maps.cockpit.unmapped_count', ' · :count without coordinates', { count: layer.unmapped_count }) : '';
        if (updatedAtEl && state.payload.generated_at) updatedAtEl.textContent = t('maps.cockpit.updated_at', ' · Updated :time', { time: state.payload.generated_at });
        if (legendEl) legendEl.innerHTML = buildLegendItems(layerKey, items, hubAnchor);
        renderWeather();
        emptyEl?.classList.toggle('d-none', items.length > 0);
        focusPillEl?.classList.toggle('d-none', !state.payload.focused_booking);
        if (focusLabelEl && state.payload.focused_booking) focusLabelEl.textContent = t('maps.cockpit.focused', 'Focused: :target', { target: state.payload.focused_booking.tracking_number || state.focusedBookingId });

        if (shipmentCockpit) map.resize();
        const scene = { circles: [], routes: [], nodes: [], markers: [] };
        const bounds = new maplibregl.LngLatBounds();
        if (hubAnchor) renderHubAnchor(hubAnchor, scene, bounds);
        items.forEach((item) => (['country_operator', 'hub', 'ops'].includes(item.kind) ? renderNetworkItem : renderTrackingItem)(item, scene, bounds, state, focusCountry, map));
        state.activeMarkers = scene.markers;
        lastBounds = bounds;
        applyScene(scene);

        if (openPopupId && state.markersById[openPopupId]) {
            const targetEntry = state.markersById[openPopupId];
            if (targetEntry.marker) {
                if (!targetEntry.marker.getPopup?.()?.isOpen?.()) {
                    targetEntry.marker.togglePopup();
                }
            } else if (targetEntry.popupHtml) {
                openNodePopup(openPopupId, targetEntry.lngLat, targetEntry.popupHtml);
            }
        } else {
            activePopupItemId = null;
        }

        state.notifyUpdate();

        if (!shouldFitBounds) return;
        const targetBounds = getTargetBounds();
        setMapResetAction(map, () => {
            const resetBounds = getTargetBounds();
            if (!resetBounds.isEmpty()) map.fitBounds(resetBounds, { padding: 48, maxZoom: 10, duration: reducedMotion ? 0 : 500 });
        });
        if (!targetBounds.isEmpty()) map.fitBounds(targetBounds, { padding: 48, maxZoom: 10, duration: reducedMotion ? 0 : 550 });
        else map.jumpTo({ center: [Number(center.lng), Number(center.lat)], zoom: Number(center.zoom || 5), pitch: 0 });
    };

    const refreshData = async (shouldFitBounds = true) => {
        const baseUrl = root.dataset.refreshUrl;
        if (!baseUrl || (!shouldFitBounds && pendingRequests > 0)) return;
        pendingRequests += 1;
        const version = ++requestVersion;
        const url = state.focusedBookingId ? `${baseUrl}${baseUrl.includes('?') ? '&' : '?'}focus_booking_id=${encodeURIComponent(state.focusedBookingId)}` : baseUrl;
        if (shouldFitBounds) loadingEl?.classList.remove('d-none');
        errorEl?.classList.add('d-none');
        try {
            const resp = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
            const nextPayload = await resp.json();
            if (version !== requestVersion) return;
            if (!nextPayload?.layers) throw new Error(t('maps.cockpit.malformed_payload', 'Malformed map payload'));
            state.payload = nextPayload;
            if (state.payload.role === 'customer'
                && !(nextPayload.layers?.[state.activeLayer]?.items?.length)
                && (nextPayload.layers?.all?.items?.length > 0)) {
                state.activeLayer = 'all';
            }
            updateCounts();
            renderLayer(state.activeLayer, shouldFitBounds && !state.lockFollow);
            if (state.lockFollow) {
                centerOnFollowTarget(250);
            }
        } catch (err) {
            if (version !== requestVersion) return;
            if (shouldFitBounds && errorTextEl) {
                errorTextEl.textContent = t('maps.cockpit.refresh_failed', 'Failed to refresh map telemetry (:reason).', {
                    reason: err?.message || t('maps.cockpit.network_error', 'network error'),
                });
            }
            if (shouldFitBounds) errorEl?.classList.remove('d-none');
        } finally {
            pendingRequests -= 1;
            if (version === requestVersion) loadingEl?.classList.add('d-none');
        }
    };

    const syncFocusedRow = (bookingId, scrollIntoView = false) => {
        document.querySelectorAll('[data-fc-focused-row="1"]').forEach((row) => {
            row.querySelector('[aria-pressed][data-cockpit-item-id]')?.setAttribute('aria-pressed', 'false');
            row.removeAttribute('data-fc-focused-row');
            row.classList.remove('bg-cyan-glow/10', 'ring-1', 'ring-cyan-glow/50');
        });
        if (!bookingId) return;
        const targets = document.querySelectorAll(`[data-cockpit-focus-map="${mapId}"][data-cockpit-item-id="${CSS.escape(String(bookingId))}"]`);
        targets.forEach((btn, idx) => {
            const row = btn.closest('tr') || btn.closest('[data-fleet-item], [data-waybill]') || btn;
            if (btn.hasAttribute('aria-pressed')) btn.setAttribute('aria-pressed', 'true');
            row.setAttribute('data-fc-focused-row', '1');
            row.classList.add('bg-cyan-glow/10', 'ring-1', 'ring-cyan-glow/50');
            if (scrollIntoView && idx === 0) row.scrollIntoView({ behavior: reducedMotion ? 'auto' : 'smooth', block: 'nearest' });
        });
    };

    const focusBooking = async (bookingId, fromMapClick = false, mode = 'route') => {
        if (!bookingId) {
            state.lockFollow = false;
            state.pendingOpenPopupId = null;
        } else if (directFocus) {
            state.lockFollow = mode === 'vehicle';
        }
        if (bookingId && mode === 'vehicle') {
            state.pendingOpenPopupId = String(bookingId);
        }
        syncLockButton();
        state.focusedBookingId = bookingId ? String(bookingId) : null;
        syncFocusedRow(state.focusedBookingId, fromMapClick);
        await refreshData(true);
    };
    state.onFocusClick = (id, mode = 'route') => focusBooking(id, true, mode);

    const releaseFocus = () => {
        if (!directFocus) {
            if (state.lockFollow) {
                state.lockFollow = false;
                syncLockButton();
            }
            return;
        }
        if (!state.focusedBookingId) return;
        requestVersion += 1;
        state.focusedBookingId = null;
        state.pendingOpenPopupId = null;
        activePopupItemId = null;
        state.lockFollow = false;
        syncLockButton();
        state.payload.focused_booking = null;
        syncFocusedRow(null);
        map.stop();
        loadingEl?.classList.add('d-none');
        renderLayer(state.activeLayer, false);
        refreshData(false);
    };
    map.on('dragstart', releaseFocus);
    map.on('fc-user-pan', releaseFocus);

    map.on('load', () => {
        ['fc-cockpit-circles', 'fc-cockpit-routes', 'fc-cockpit-nodes'].forEach((id) => map.addSource(id, { type: 'geojson', data: fc() }));
        [
            { id: 'fc-cockpit-circles-fill', type: 'fill', source: 'fc-cockpit-circles', paint: { 'fill-color': ['get', 'fill'], 'fill-opacity': ['get', 'fillOpacity'] } },
            { id: 'fc-cockpit-circles-line', type: 'line', source: 'fc-cockpit-circles', paint: { 'line-color': ['get', 'stroke'], 'line-width': 1.4, 'line-opacity': ['get', 'strokeOpacity'], 'line-dasharray': [4, 4] } },
            { id: 'fc-cockpit-routes-line', type: 'line', source: 'fc-cockpit-routes', paint: { 'line-color': ['get', 'color'], 'line-width': 2.5, 'line-opacity': ['get', 'opacity'], 'line-dasharray': [4, 3] } },
            { id: 'fc-cockpit-nodes-circle', type: 'circle', source: 'fc-cockpit-nodes', paint: { 'circle-radius': ['get', 'radius'], 'circle-color': ['get', 'fill'], 'circle-opacity': ['get', 'opacity'], 'circle-stroke-width': 2, 'circle-stroke-color': '#F8FAFC' } },
        ].forEach((layerDef) => map.addLayer(layerDef));
        mountTrailLayers(map, 'fc-cockpit-focus-trail');
        map.on('click', 'fc-cockpit-nodes-circle', (ev) => {
            const feat = ev.features?.[0];
            if (!feat) return;
            openNodePopup(feat.properties.id, feat.geometry.coordinates, feat.properties.popupHtml);
            const entry = state.markersById[String(feat.properties.id)];
            if (!directFocus && entry?.item?.kind === 'cargo') focusBooking(entry.item.id, true);
        });
        map.on('mouseenter', 'fc-cockpit-nodes-circle', () => { map.getCanvas().style.cursor = 'pointer'; });
        map.on('mouseleave', 'fc-cockpit-nodes-circle', () => { map.getCanvas().style.cursor = ''; });
        if (directFocus) {
            map.addLayer({ id: 'fc-cockpit-routes-hit', type: 'line', source: 'fc-cockpit-routes', paint: { 'line-width': 18, 'line-opacity': 0 } });
            map.on('click', 'fc-cockpit-routes-hit', (ev) => {
                const id = ev.features?.[0]?.properties?.bookingId;
                if (id) focusBooking(id, true, 'route');
            });
            map.on('mouseenter', 'fc-cockpit-routes-hit', () => { map.getCanvas().style.cursor = 'pointer'; });
            map.on('mouseleave', 'fc-cockpit-routes-hit', () => { map.getCanvas().style.cursor = ''; });
        }
        layersReady = true;
        applyScene(pendingScene);
    });

    root.querySelectorAll('[data-layer-switch]').forEach((btn) => btn.addEventListener('click', () => renderLayer(btn.dataset.layerSwitch, true)));
    q('[data-map-refresh]')?.addEventListener('click', () => refreshData(true));
    q('[data-map-retry]')?.addEventListener('click', () => refreshData(true));
    q('[data-map-exit-focus]')?.addEventListener('click', () => focusBooking(null));
    q('[data-map-fit-route]')?.addEventListener('click', () => {
        if (state.lockFollow) {
            state.lockFollow = false;
            syncLockButton();
        }
        const targetBounds = getTargetBounds();
        if (!targetBounds.isEmpty()) map.fitBounds(targetBounds, { padding: 48, maxZoom: 10, duration: reducedMotion ? 0 : 500 });
        else map.flyTo({ center: [Number(center.lng), Number(center.lat)], zoom: Number(center.zoom || 5), pitch: 0, duration: reducedMotion ? 0 : 500 });
    });
    lockBtn?.addEventListener('click', () => {
        state.lockFollow = !state.lockFollow;
        if (state.lockFollow) {
            if (!Object.keys(state.markersById).length && (state.payload.layers?.cargo?.items || []).length > 0) {
                renderLayer('cargo', false);
            }
            const target = findFollowEntry();
            if (!target) {
                state.lockFollow = false;
                syncLockButton();
                return;
            }
            if (!state.focusedBookingId && target.entry?.item?.kind === 'cargo') {
                state.focusedBookingId = target.id;
                syncFocusedRow(target.id, true);
                refreshData(false);
            }
            centerOnFollowTarget(450);
        }
        syncLockButton();
    });

    const controller = {
        map, focusBooking,
        switchLayer(layerKey) {
            if (state.payload.layers?.[layerKey] && state.activeLayer !== layerKey) {
                renderLayer(layerKey, true);
            }
        },
        focusItem(preferredLayer, itemId) {
            const targetKey = String(itemId);
            if (directFocus && state.focusedBookingId === targetKey) {
                focusBooking(null);
                return true;
            }
            const layers = state.payload.layers || {};
            if (preferredLayer && layers[preferredLayer] && state.activeLayer !== preferredLayer) renderLayer(preferredLayer, false);
            const entry = state.markersById[targetKey];
            const isCargoFocus = entry ? entry.item?.kind === 'cargo' : ((!preferredLayer || preferredLayer === 'cargo') && Boolean(root.dataset.refreshUrl));
            if (isCargoFocus) {
                focusBooking(targetKey, false, shipmentCockpit ? 'vehicle' : 'route');
                if (!entry) return false;
            } else {
                if (!entry) return false;
                state.focusedBookingId = null;
                state.payload.focused_booking = null;
                focusPillEl?.classList.add('d-none');
                syncFocusedRow(targetKey, false);
                if (entry.marker && !entry.marker.getPopup()?.isOpen()) {
                    entry.marker.togglePopup();
                } else if (!entry.marker && entry.popupHtml) {
                    openNodePopup(targetKey, entry.lngLat, entry.popupHtml);
                }
            }
            map.flyTo({ center: entry.lngLat, zoom: Math.max(map.getZoom(), 7.5), pitch: 0, essential: !reducedMotion });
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
    if (shipmentCockpit) {
        const timer = setInterval(() => {
            if (document.visibilityState !== 'hidden') refreshData(false);
        }, 15000);
        map.once('remove', () => clearInterval(timer));
    }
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
            const trigger = ev.target.closest('[data-cockpit-focus-map], [data-focus-booking-id]');
            if (trigger) {
                const mapId = trigger.dataset.cockpitFocusMap || document.querySelector('[data-cockpit-map-root]')?.dataset?.cockpitMapRoot;
                const itemId = trigger.dataset.cockpitItemId || trigger.dataset.focusBookingId || '';
                if (mapId && itemId) controllers[mapId]?.focusItem(trigger.dataset.cockpitLayer || '', itemId);
            }
            if (ev.target.closest('#sidebarToggle, #sidebarToggleTop')) setTimeout(() => Object.values(controllers).forEach((c) => c.invalidateSize()), 250);
        });
    }
    return controllers;
}

if (typeof window !== 'undefined') {
    window.FastCargoCockpitMaps = Object.assign(window.FastCargoCockpitMaps || {}, { initAll: initCockpitMaps, init: initCockpitMap });
    window.FastCargoNetworkMap = { renderHubAnchor, renderNetworkItem, renderItem: renderNetworkItem };
    window.FastCargoTrackingMap = { renderItem: renderTrackingItem, renderTrackingItem, subscribeFleetTelemetry };
}
