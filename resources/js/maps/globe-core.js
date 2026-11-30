import maplibregl from 'maplibre-gl';
import { ESRI_TILE_URLS, createAmbientGlobeMap } from './ambient-globe-map.js';
import { attachCountryGeofenceLayer } from './country-geofence-layer.js';
import { ASEAN_CAMERA, attachQuaternionOrbit } from './globe-quaternion-orbit.js';
import { addMapControls } from './operational-map-controls.js';
import { attachTileFallback, buildVectorMapStyle } from './map-style-vector.js';
import { MAX_OPERATIONAL_ZOOM, constrainCamera, syncZoomButtons } from './map-viewport-bounds.js';
import { t, translateStatus } from '../ui/i18n.js';

export { ESRI_TILE_URLS, maplibregl };

export const MARKER_STYLES = {
    cargo: { fill: '#38BDF8', radius: 8, get label() { return t('maps.marker.cargo', 'Running Cargo'); } },
    admin_action: { fill: '#FBBF24', radius: 9, get label() { return t('maps.marker.admin_action', 'Needs Admin Action'); } },
    delivered: { fill: '#10B981', radius: 7, get label() { return t('maps.marker.delivered', 'Delivered'); } },
    manifest: { fill: '#0284C7', radius: 8, get label() { return t('maps.marker.manifest', 'Active Manifest'); } },
    ops_active: { fill: '#10B981', radius: 8, get label() { return t('maps.marker.ops_active', 'Officer On Duty'); } },
    ops_off: { fill: '#F59E0B', radius: 8, get label() { return t('maps.marker.ops_off', 'Officer Off Duty'); } },
    country_operator: { fill: '#818CF8', radius: 11, get label() { return t('maps.marker.country_operator', 'Country Operator (ON)'); } },
    gateway_hub: { fill: '#10B981', radius: 10, get label() { return t('maps.marker.gateway_hub', 'Gateway Hub'); } },
    provincial_hub: { fill: '#38BDF8', radius: 8, get label() { return t('maps.marker.provincial_hub', 'Provincial Hub'); } },
    local_hub: { fill: '#818CF8', radius: 7, get label() { return t('maps.marker.local_hub', 'Network Hub'); } },
    pending_hub: { fill: '#F59E0B', radius: 9, get label() { return t('maps.marker.pending_hub', 'Pending Hub Proposal'); } },
    inactive_hub: { fill: '#64748B', radius: 7, get label() { return t('maps.marker.inactive_hub', 'Inactive Hub'); } },
    hub_anchor: { fill: '#0F172A', radius: 9, get label() { return t('maps.marker.hub_anchor', 'Assigned Station Hub'); } },
};

export function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

export function sanitizeInternalUrl(url) {
    return typeof url === 'string' && /^\/(?![/\\])[^\x00-\x1f\x7f]*$/.test(url) ? url : null;
}

export function createGeoJsonCircle(center, radiusKm, steps = 64) {
    const lng = Array.isArray(center) ? Number(center[0]) : Number(center?.lng ?? center?.lon);
    const lat = Array.isArray(center) ? Number(center[1]) : Number(center?.lat);
    const radius = Math.max(0.1, Number(radiusKm) || 1);
    const earthRadiusKm = 6371.0088;
    const latRad = (lat * Math.PI) / 180;
    const segs = Math.max(3, Number(steps) || 64);
    const coords = [];

    for (let i = 0; i < segs; i += 1) {
        const theta = (i / segs) * (2 * Math.PI);
        const dLat = (radius / earthRadiusKm) * Math.sin(theta);
        const dLng = (radius / (earthRadiusKm * Math.max(0.1, Math.cos(latRad)))) * Math.cos(theta);
        coords.push([lng + (dLng * 180) / Math.PI, lat + (dLat * 180) / Math.PI]);
    }
    coords.push([...coords[0]]);

    return {
        type: 'Feature',
        properties: { radiusKm: radius },
        geometry: {
            type: 'Polygon',
            coordinates: [coords],
        },
    };
}

export function buildLegendItems(layerKey, items, hubAnchor) {
    const types = new Set();
    (items || []).forEach((item) => {
        if (item?.marker_type) {
            types.add(item.marker_type);
        }
    });
    if (hubAnchor) {
        types.add('hub_anchor');
    }
    if (types.size === 0) {
        if (layerKey === 'ops' || layerKey === 'pjh') {
            types.add('ops_active');
            types.add('ops_off');
        } else if (layerKey === 'country_ops') {
            types.add('country_operator');
        } else if (layerKey === 'hubs') {
            types.add('gateway_hub');
            types.add('provincial_hub');
            types.add('local_hub');
        } else if (layerKey === 'manifest') {
            types.add('manifest');
        } else {
            types.add('cargo');
        }
    }

    return Array.from(types).map((typeKey) => {
        const cfg = MARKER_STYLES[typeKey] || MARKER_STYLES.cargo;
        return `<span class="cockpit-legend-item"><span class="cockpit-legend-dot" style="background-color:${cfg.fill};"></span><span>${escapeHtml(cfg.label)}</span></span>`;
    }).join('');
}

export function buildStandardPopup(item) {
    const safeUrl = sanitizeInternalUrl(item?.detail_url);
    const gps = item.gps;
    const hub = item.hub;
    const evidence = Object.hasOwn(item, 'gps') ? [
        [t('maps.location.last_gps', 'Last GPS fix'), gps
            ? `${gps.latitude.toFixed(5)}, ${gps.longitude.toFixed(5)} · ${gps.display_time} · ${t('maps.location.age', ':seconds s old', { seconds: gps.age_seconds })}`
            : t('maps.location.unavailable', 'Unavailable')],
        [t('maps.location.last_hub', 'Last recorded at hub'), hub
            ? `${hub.name} · ${hub.display_time}`
            : t('maps.location.unavailable', 'Unavailable')],
    ].map(([label, value], index) => (
        `<div style="margin-top:8px;font-size:12px"><strong>${escapeHtml(label)}</strong><br>${escapeHtml(value)}` +
        (index === 0 && gps?.stale ? ` <strong style="color:#FBBF24">${escapeHtml(t('maps.location.stale', 'Stale GPS'))}</strong>` : '') + '</div>'
    )).join('') : '';
    return `<div class="fc-map-popup" style="min-width:210px;line-height:1.45;">` +
        `<div style="font-weight:700;color:#F8FAFC;">${escapeHtml(item?.title)}</div>` +
        `<div style="font-size:12px;color:#94A3B8;margin-top:2px;">${escapeHtml(item?.subtitle)}</div>` +
        `<div style="margin:6px 0;"><span class="fc-badge fc-badge-cyan">${escapeHtml(translateStatus(item?.status))}</span></div>` +
        `<div style="font-size:12px;color:#CBD5E1;">${escapeHtml(item?.meta)}</div>` +
        evidence +
        (safeUrl
            ? `<div style="margin-top:8px;"><a href="${escapeHtml(safeUrl)}" class="fc-btn fc-btn-primary" style="min-height:28px;padding:4px 10px;font-size:12px;text-decoration:none;">${escapeHtml(item?.detail_label || t('maps.open_detail', 'Open Detail'))}</a></div>`
            : '') +
        `</div>`;
}

const operationalMaps = new WeakMap();

function readViewportSize(container) {
    return { width: container?.clientWidth || 640, height: container?.clientHeight || 480 };
}

function syncMapBounds(map, container, state) {
    const { width, height } = readViewportSize(container);
    const next = constrainCamera({ center: map.getCenter(), zoom: map.getZoom(), flat: true, width, height });
    state.minZoom = next.minZoom;
    map.setMinZoom?.(next.minZoom);
    map.setMaxZoom?.(MAX_OPERATIONAL_ZOOM);
    const cur = map.getCenter();
    if (Math.abs(map.getZoom() - next.zoom) > 1e-4 || Math.abs(cur.lng - next.center[0]) > 1e-5 || Math.abs(cur.lat - next.center[1]) > 1e-5) {
        map.jumpTo({ center: next.center, zoom: next.zoom });
    }
    syncZoomButtons(container, map.getZoom(), state.minZoom, MAX_OPERATIONAL_ZOOM);
}

function createOperationalMap(container, options) {
    const initialSize = readViewportSize(container);
    const initialCamera = constrainCamera({
        center: options.center || ASEAN_CAMERA.center,
        zoom: options.zoom ?? ASEAN_CAMERA.zoom,
        flat: true,
        ...initialSize,
    });
    const state = { minZoom: initialCamera.minZoom, onReset: options.onReset };
    const map = new maplibregl.Map({
        container,
        style: buildVectorMapStyle(),
        center: initialCamera.center,
        zoom: initialCamera.zoom,
        minZoom: state.minZoom,
        maxZoom: MAX_OPERATIONAL_ZOOM,
        pitch: 0,
        bearing: 0,
        maxPitch: 0,
        fadeDuration: 0,
        maxTileCacheSize: 512,
        dragRotate: false,
        touchPitch: false,
        renderWorldCopies: false,
        attributionControl: options.attributionControl !== false,
        transformConstrain(center, zoom) {
            const clamped = constrainCamera({ center, zoom, ...readViewportSize(container) });
            state.minZoom = clamped.minZoom;
            return { center: new maplibregl.LngLat(clamped.center[0], clamped.center[1]), zoom: clamped.zoom };
        },
    });
    map.touchZoomRotate.disableRotation();
    map.keyboard?.disableRotation();
    attachQuaternionOrbit(map);
    attachTileFallback(map);
    operationalMaps.set(map, state);
    attachCountryGeofenceLayer(map);
    if (!options.hideControls) addMapControls(map, container, state, options.navPosition);

    const updateButtons = () => syncZoomButtons(container, map.getZoom(), state.minZoom, MAX_OPERATIONAL_ZOOM);
    map.on('zoom', updateButtons);
    map.on('moveend', updateButtons);
    map.on('resize', () => syncMapBounds(map, container, state));
    if (typeof ResizeObserver !== 'undefined' && container instanceof Element) {
        const observer = new ResizeObserver(() => {
            map.resize();
            syncMapBounds(map, container, state);
        });
        observer.observe(container);
        map.once('remove', () => observer.disconnect());
    }

    return map;
}

export function setMapResetAction(map, callback) {
    const state = operationalMaps.get(map);
    if (!state) return;
    state.onReset = typeof callback === 'function' ? callback : null;
    state.updateResetLabel?.();
}

export function createGlobeMap(container, options = {}) {
    if (typeof container === 'string') container = document.getElementById(container);
    if (options.interactive === false || container?.id === 'landingGlobeMap') {
        return createAmbientGlobeMap(container, options);
    }
    return createOperationalMap(container, options);
}

export function createFlatMap(container, options = {}) {
    if (typeof container === 'string') container = document.getElementById(container);
    return createOperationalMap(container, options);
}

export function setMapDimensionMode(map, container) {
    const state = operationalMaps.get(map);
    if (state) syncMapBounds(map, container, state);
}

if (typeof window !== 'undefined') {
    window.FastCargoMapsCore = {
        maplibregl,
        ESRI_TILE_URLS,
        MARKER_STYLES,
        escapeHtml,
        sanitizeInternalUrl,
        createGeoJsonCircle,
        buildLegendItems,
        buildStandardPopup,
        createGlobeMap,
        createFlatMap,
        setMapDimensionMode,
        setMapResetAction,
    };
}
