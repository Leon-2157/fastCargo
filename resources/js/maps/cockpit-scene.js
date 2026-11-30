import maplibregl from 'maplibre-gl';
import { MARKER_STYLES, buildStandardPopup, createGeoJsonCircle, escapeHtml, sanitizeInternalUrl } from './globe-core.js';
import { createVehicleMarker, normalizeMode, smoothMoveMarker } from './vehicle-markers.js';
import { bindVehiclePopup } from './vehicle-popup.js';
import { connectFleetSocket } from './telemetry-socket.js';
import { t } from '../ui/i18n.js';

const nodeFeat = (id, coordinates, radius, fill, opacity, popupHtml) => ({ type: 'Feature', properties: { id, radius, fill, opacity, popupHtml }, geometry: { type: 'Point', coordinates } });

const weatherColors = { clear: '#FDE047', cloud: '#CBD5E1', precipitation: '#60A5FA', other: '#C4B5FD' };

export function renderDepartureWeather(map, hubs, markers) {
    markers.splice(0).forEach((marker) => marker.remove());
    for (const hub of hubs) {
        const first = hub.departures[0];
        const category = t(`maps.weather.${first.category}`, first.condition);
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'fc-departure-weather-marker';
        button.dataset.weatherHub = hub.hub_id;
        button.style.setProperty('--forecast-color', weatherColors[first.category] || weatherColors.other);
        button.setAttribute('aria-label', `${hub.name} · ${category} · ${first.valid_display}`);
        button.title = button.getAttribute('aria-label');
        const renderDeparture = (departure) => {
            const url = sanitizeInternalUrl(departure.url);
            return '<li style="margin-top:8px">' +
                (url ? `<a class="underline" href="${escapeHtml(url)}">${escapeHtml(departure.manifest)}</a>` : escapeHtml(departure.manifest)) +
                `<br>${escapeHtml(departure.condition)} · ${escapeHtml(departure.valid_display)}` +
                `<br>${escapeHtml(departure.source)} · ${escapeHtml(t('maps.weather.retrieved', 'Retrieved :time', { time: departure.fetched_display }))}</li>`;
        };
        const popup = new maplibregl.Popup({ offset: 14 }).setHTML(
            `<div class="fc-map-popup" style="min-width:210px"><strong>${escapeHtml(hub.name)}</strong>` +
            `<ul style="max-height:180px;overflow-y:auto">${hub.departures.map(renderDeparture).join('')}</ul></div>`
        );
        const marker = new maplibregl.Marker({ element: button, offset: [12, -12] })
            .setLngLat([hub.lng, hub.lat]).setPopup(popup).addTo(map);
        markers.push(marker);
    }
}

export function departureWeatherLegend(hubs) {
    const categories = new Set(hubs.flatMap((hub) => hub.departures.map((departure) => departure.category)));
    return Array.from(categories).map((category) =>
        `<span class="cockpit-legend-item"><span class="cockpit-legend-dot" style="background-color:${weatherColors[category] || weatherColors.other};"></span>${escapeHtml(t(`maps.weather.${category}`, category))}</span>`
    ).join('');
}

export function renderHubAnchor(hubAnchor, scene, bounds) {
    if (!hubAnchor || !Number.isFinite(Number(hubAnchor.lat)) || !Number.isFinite(Number(hubAnchor.lng))) return;
    const lngLat = [Number(hubAnchor.lng), Number(hubAnchor.lat)];
    bounds.extend(lngLat);
    if (Number(hubAnchor.radius_km) > 0) {
        const poly = createGeoJsonCircle(lngLat, Number(hubAnchor.radius_km), 64);
        poly.properties = { fill: '#38BDF8', fillOpacity: 0.08, stroke: '#38BDF8', strokeOpacity: 0.55 };
        scene.circles.push(poly);
    }
    const popupHtml = `<div class="fc-map-popup" style="min-width:190px;"><div style="font-weight:700;color:#F8FAFC;">${escapeHtml(hubAnchor.name)}</div><div style="font-size:12px;color:#94A3B8;">${escapeHtml(hubAnchor.id)} &middot; ${escapeHtml(hubAnchor.city)}</div><div style="margin-top:6px;"><span class="fc-badge fc-badge-cyan">${escapeHtml(t('maps.marker.hub_anchor', 'Assigned Station Hub'))}</span></div></div>`;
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
    const isDimmed = Boolean((focusCountry && item.country_code && String(item.country_code).toUpperCase() !== String(focusCountry).toUpperCase()) || (state.focusedBookingId && String(item.id) !== String(state.focusedBookingId)));
    const geomSegments = item.route_geometry?.segments;
    if (Array.isArray(geomSegments) && geomSegments.length > 0 && (state.payload.role === 'customer' || String(item.id) !== String(state.focusedBookingId))) {
        geomSegments.forEach((seg) => {
            if (!Array.isArray(seg.coordinates) || seg.coordinates.length < 2) return;
            seg.coordinates.forEach((c) => bounds.extend(c));
            const color = seg.transport_mode === 'TRUCK' ? '#F59E0B' : seg.transport_mode === 'AIR' ? '#818CF8' : '#38BDF8';
            scene.routes.push({ type: 'Feature', properties: { bookingId: String(item.id), color, opacity: isDimmed ? 0.18 : 0.78 }, geometry: { type: 'LineString', coordinates: seg.coordinates } });
        });
    } else if (item.origin && item.destination && (state.payload.role === 'customer' || String(item.id) !== String(state.focusedBookingId))) {
        const [orig, dest] = [[Number(item.origin.lng), Number(item.origin.lat)], [Number(item.destination.lng), Number(item.destination.lat)]];
        bounds.extend(orig).extend(dest);
        scene.routes.push({ type: 'Feature', properties: { bookingId: String(item.id), color: item.marker_type === 'manifest' ? '#38BDF8' : '#818CF8', opacity: isDimmed ? 0.18 : 0.82 }, geometry: { type: 'LineString', coordinates: [orig, lngLat, dest] } });
    }
    const popupHtml = buildStandardPopup(item);
    if (map && (item.is_moving || (item.marker_type === 'manifest' && item.transport_mode))) {
        const marker = createVehicleMarker(map, lngLat, item.transport_mode || 'SEA', item.heading || 0);
        const updatePopup = bindVehiclePopup(marker, { ...item, route: item.subtitle, title: item.title });
        marker.getElement()?.addEventListener('click', (event) => {
            event.stopPropagation();
            if (item.kind === 'cargo') {
                state.pendingOpenPopupId = String(item.id);
                state.onFocusClick?.(item.id, 'vehicle');
            }
        });
        scene.markers.push(marker);
        return (state.markersById[String(item.id)] = { lngLat, popupHtml, marker, item, updatePopup });
    }
    const style = MARKER_STYLES[item.marker_type] || MARKER_STYLES.cargo;
    scene.nodes.push(nodeFeat(String(item.id), lngLat, style.radius, style.fill, isDimmed ? 0.25 : 1, popupHtml));
    return (state.markersById[String(item.id)] = { lngLat, popupHtml, marker: null, item });
}

export function subscribeFleetTelemetry(map, state, updatedAtEl, root, refreshSilently) {
    if (!map || state.echoSubscribed) return;
    state.echoSubscribed = true;
    state.liveFleetMarkers = state.liveFleetMarkers || {};

    const isAuthorizedTelemetry = (data) => {
        const role = state.payload?.role || '';
        if (role === 'admin') return true;
        if (role === 'customer') {
            return Boolean(data.cargo_booking_id && state.markersById[String(data.cargo_booking_id)]);
        }
        const cargoItems = state.payload?.layers?.cargo?.items || [];
        const manifestItems = state.payload?.layers?.manifest?.items || [];
        const hasBooking = Boolean(
            data.cargo_booking_id
            && (state.markersById[String(data.cargo_booking_id)] || cargoItems.some((item) => String(item.id) === String(data.cargo_booking_id)))
        );
        const hasManifest = Boolean(
            data.manifest_id
            && (state.markersById[String(data.manifest_id)] || manifestItems.some((item) => String(item.id) === String(data.manifest_id)))
        );
        return hasBooking || hasManifest;
    };

    const onEvent = (data) => {
        if (!data || !Number.isFinite(Number(data.latitude)) || !Number.isFinite(Number(data.longitude))) return;
        if (!isAuthorizedTelemetry(data)) return;

        const lngLat = [Number(data.longitude), Number(data.latitude)];
        const mode = normalizeMode(data.transport_mode);
        const heading = Number(data.heading_degrees || 0);
        const isManifestLayer = state.activeLayer === 'manifest';

        if (isManifestLayer) {
            const trackedManifest = data.manifest_id ? state.markersById[String(data.manifest_id)] : null;
            if (!trackedManifest) return;
            trackedManifest.lngLat = lngLat;
            trackedManifest.updatePopup?.(data);
            if (trackedManifest.marker) smoothMoveMarker(trackedManifest.marker, lngLat, heading, 850);
            return;
        }

        const key = `fleet_${data.cargo_booking_id || data.leg_id || data.manifest_id || data.device_id || 'live'}`;
        const tracked = data.cargo_booking_id ? state.markersById[String(data.cargo_booking_id)] : null;

        if (tracked) {
            tracked.lngLat = lngLat;
            const position = tracked.item?.leg_positions?.[data.leg_id];
            if (position && tracked.item.status !== 'DELIVERED' && Number.isFinite(Number(data.fraction))) {
                const fraction = Math.max(0, Math.min(1, Number(data.fraction)));
                tracked.item.progress_pct = Math.min(99, Math.round(100 * (position.index + fraction) / tracked.item.leg_count));
                tracked.item.realtime_location = (fraction === 1 ? position.at : position.towards) || tracked.item.realtime_location;
                state.notifyUpdate?.();
            }
            tracked.updatePopup?.(data);
            if (tracked.marker) {
                smoothMoveMarker(tracked.marker, lngLat, heading, 850);
                if (state.liveFleetMarkers[key]) {
                    state.liveFleetMarkers[key].remove();
                    delete state.liveFleetMarkers[key];
                }
            } else {
                if (state.liveFleetMarkers[key]) smoothMoveMarker(state.liveFleetMarkers[key], lngLat, heading, 850);
                else {
                    const m = createVehicleMarker(map, lngLat, mode, heading);
                    m.fcUpdatePopup = bindVehiclePopup(m, data);
                    m.getElement()?.addEventListener('click', (event) => {
                        event.stopPropagation();
                        state.pendingOpenPopupId = String(data.cargo_booking_id);
                        state.onFocusClick?.(data.cargo_booking_id, 'vehicle');
                    });
                    state.liveFleetMarkers[key] = m;
                }
                state.liveFleetMarkers[key].fcUpdatePopup?.(data);
            }
            if (state.lockFollow && (!state.focusedBookingId || String(state.focusedBookingId) === String(data.cargo_booking_id))) {
                map.easeTo({ center: lngLat, duration: 250 });
            }
        } else if (state.payload?.role === 'admin') {
            if (state.liveFleetMarkers[key]) smoothMoveMarker(state.liveFleetMarkers[key], lngLat, heading, 850);
            else {
                const m = createVehicleMarker(map, lngLat, mode, heading);
                m.fcUpdatePopup = bindVehiclePopup(m, data);
                m.getElement()?.addEventListener('click', (event) => {
                    event.stopPropagation();
                    state.onFocusClick?.(data.cargo_booking_id, 'vehicle');
                });
                state.liveFleetMarkers[key] = m;
            }
            state.liveFleetMarkers[key].fcUpdatePopup?.(data);
        }

        if (updatedAtEl) {
            updatedAtEl.textContent = t('maps.cockpit.position_update', ' · :source (:mode): :target', {
                source: t(`maps.vehicle.position_sources.${data.position_source}`, t('maps.vehicle.position', 'Position')),
                mode: t(`maps.mode.${mode}`, mode),
                target: data.corridor || data.carrier_name || t('maps.cockpit.transit', 'Transit'),
            });
        }
    };
    const disconnect = connectFleetSocket({ pusherKey: root?.dataset?.pusherKey || '', pusherHost: root?.dataset?.pusherHost || '', pusherPort: root?.dataset?.pusherPort || '6001', pollFn: typeof refreshSilently === 'function' ? refreshSilently : null, pollIntervalMs: 2500, onEvent, onStatus: (connected) => { state.wsConnected = Boolean(connected); } });
    map.once('remove', () => disconnect?.());
}

