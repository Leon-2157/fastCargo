import maplibregl from 'maplibre-gl';
import { ESRI_TILE_URLS, GLOBE_SKY_SPEC, MAP_STYLE_PRESETS, attachLayerSwitcher, createAmbientGlobeMap } from './ambient-globe-map.js';
import { attachCountryGeofenceLayer } from './country-geofence-layer.js';
import { ASEAN_CAMERA, attachQuaternionOrbit } from './globe-quaternion-orbit.js';
import { attachSpaceStarfield } from './globe-space-controls.js';
import { buildVectorMapStyle } from './map-style-vector.js';

export { ESRI_TILE_URLS, MAP_STYLE_PRESETS, attachLayerSwitcher };

export const MARKER_STYLES = {
    cargo: { fill: '#38BDF8', radius: 8, label: 'Running Cargo' },
    delivered: { fill: '#10B981', radius: 7, label: 'Delivered' },
    manifest: { fill: '#0284C7', radius: 8, label: 'Active Manifest' },
    ops_active: { fill: '#10B981', radius: 8, label: 'Officer On Duty' },
    ops_off: { fill: '#F59E0B', radius: 8, label: 'Officer Off Duty' },
    country_operator: { fill: '#818CF8', radius: 11, label: 'Country Operator (ON)' },
    gateway_hub: { fill: '#10B981', radius: 10, label: 'Gateway Hub' },
    provincial_hub: { fill: '#38BDF8', radius: 8, label: 'Provincial Hub' },
    local_hub: { fill: '#818CF8', radius: 7, label: 'Network Hub' },
    pending_hub: { fill: '#F59E0B', radius: 9, label: 'Pending Hub Proposal' },
    inactive_hub: { fill: '#64748B', radius: 7, label: 'Inactive Hub' },
    hub_anchor: { fill: '#0F172A', radius: 9, label: 'Assigned Station Hub' },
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
    return `<div class="fc-map-popup" style="min-width:210px;line-height:1.45;">` +
        `<div style="font-weight:700;color:#F8FAFC;">${escapeHtml(item?.title)}</div>` +
        `<div style="font-size:12px;color:#94A3B8;margin-top:2px;">${escapeHtml(item?.subtitle)}</div>` +
        `<div style="margin:6px 0;"><span class="fc-badge fc-badge-cyan">${escapeHtml(item?.status)}</span></div>` +
        `<div style="font-size:12px;color:#CBD5E1;">${escapeHtml(item?.meta)}</div>` +
        (safeUrl
            ? `<div style="margin-top:8px;"><a href="${escapeHtml(safeUrl)}" class="fc-btn fc-btn-primary" style="min-height:28px;padding:4px 10px;font-size:12px;text-decoration:none;">${escapeHtml(item?.detail_label || 'Open Detail')}</a></div>`
            : '') +
        `</div>`;
}

const operationalMaps = new WeakMap();

function createOperationalMap(container, options, flat) {
    const state = { flat, controls: null, starfield: null, options };
    const map = new maplibregl.Map({
        container,
        style: { ...buildVectorMapStyle(flat ? 'mercator' : 'globe'), ...(flat ? {} : { sky: GLOBE_SKY_SPEC }) },
        center: options.center || ASEAN_CAMERA.center,
        zoom: options.zoom ?? ASEAN_CAMERA.zoom,
        pitch: flat ? 0 : options.pitch ?? ASEAN_CAMERA.pitch,
        bearing: flat ? 0 : options.bearing ?? 0,
        maxPitch: flat ? 0 : 60,
        dragRotate: false,
        touchPitch: false,
        renderWorldCopies: false,
        attributionControl: options.attributionControl !== false,
        transformConstrain(center, zoom) {
            const limit = state.flat ? 85.051129 : 89.999;
            return {
                center: new maplibregl.LngLat(center.lng, Math.max(-limit, Math.min(limit, center.lat))),
                zoom: Math.max(0, Math.min(22, zoom)),
            };
        },
        transformRequest(url, type) {
            const glyph = type === 'Glyphs' && url.match(/\/fonts\/Noto(?:%20| )Sans(?:%20| )Regular\/(0-255|256-511|8192-8447)\.pbf$/);
            return { url: glyph ? '/data/glyphs/noto-sans-regular/' + glyph[1] + '.pbf' : url };
        },
    });
    map.touchZoomRotate.disableRotation();
    state.orbit = attachQuaternionOrbit(map);
    operationalMaps.set(map, state);
    attachCountryGeofenceLayer(map);
    refreshMapControls(map, container, state);

    return map;
}

function refreshMapControls(map, container, state) {
    state.orbit(!state.flat);
    state.starfield?.destroy();
    state.starfield = state.flat || state.options.disableStarfield ? null : attachSpaceStarfield(map, container);
    if (state.controls) map.removeControl(state.controls);
    if (state.options.hideControls) return;

    const navigation = new maplibregl.NavigationControl({ showCompass: !state.flat, visualizePitch: !state.flat });
    state.controls = {
        onAdd() {
            const group = navigation.onAdd(map);
            if (!state.flat) {
                const compass = group.querySelector('.maplibregl-ctrl-compass');
                compass?.addEventListener('click', () => map.easeTo({ bearing: 0, pitch: 15 }));
                const reset = document.createElement('button');
                reset.type = 'button';
                reset.className = 'fc-map-reset';
                reset.textContent = document.documentElement.lang.startsWith('id') ? 'Reset Tampilan ASEAN' : 'Reset ASEAN View';
                reset.addEventListener('click', () => map.flyTo(ASEAN_CAMERA));
                group.append(reset);
            }
            return group;
        },
        onRemove() {
            navigation.onRemove();
        },
    };
    map.addControl(state.controls, state.options.navPosition || 'top-right');
}

export function createGlobeMap(container, options = {}) {
    if (typeof container === 'string') container = document.getElementById(container);
    if (options.interactive === false || container.id === 'landingGlobeMap') {
        return createAmbientGlobeMap(container, options);
    }
    return createOperationalMap(container, options, false);
}

export function createFlatMap(container, options = {}) {
    if (typeof container === 'string') container = document.getElementById(container);
    return createOperationalMap(container, options, true);
}

export function setMapDimensionMode(map, container, mode) {
    const state = operationalMaps.get(map);
    const flat = mode === '2d';
    if (!state || flat === state.flat) return;
    state.flat = flat;
    map.setProjection({ type: flat ? 'mercator' : 'globe' });
    map.setSky(flat ? {} : GLOBE_SKY_SPEC);
    map.setMaxPitch(flat ? 0 : 60);
    map.jumpTo({ pitch: flat ? 0 : ASEAN_CAMERA.pitch, bearing: 0 });
    refreshMapControls(map, container, state);
}

if (typeof window !== 'undefined') {
    window.FastCargoMapsCore = {
        maplibregl,
        ESRI_TILE_URLS,
        MAP_STYLE_PRESETS,
        MARKER_STYLES,
        escapeHtml,
        sanitizeInternalUrl,
        createGeoJsonCircle,
        buildLegendItems,
        buildStandardPopup,
        createGlobeMap,
        createFlatMap,
        setMapDimensionMode,
        attachLayerSwitcher,
    };
}
