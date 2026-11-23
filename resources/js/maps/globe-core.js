import maplibregl from 'maplibre-gl';
import { attachSpaceStarfield, attachTrackpadControls } from './globe-space-controls.js';

export const ESRI_TILE_URLS = {
    World_Imagery: 'https://services.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
    World_Boundaries_and_Places: 'https://services.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}',
    World_Transportation: 'https://services.arcgisonline.com/ArcGIS/rest/services/Reference/World_Transportation/MapServer/tile/{z}/{y}/{x}',
    World_Ocean_Base: 'https://services.arcgisonline.com/ArcGIS/rest/services/Ocean/World_Ocean_Base/MapServer/tile/{z}/{y}/{x}',
    World_Ocean_Reference: 'https://services.arcgisonline.com/ArcGIS/rest/services/Ocean/World_Ocean_Reference/MapServer/tile/{z}/{y}/{x}',
    World_Topo_Map: 'https://services.arcgisonline.com/ArcGIS/rest/services/World_Topo_Map/MapServer/tile/{z}/{y}/{x}',
    OpenStreetMap: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
};

export const MAP_STYLE_PRESETS = {
    satellite_hybrid: { label: 'Esri Satellite Hybrid', layers: ['fc-layer-sat-base', 'fc-layer-sat-boundaries', 'fc-layer-sat-transport'] },
    ocean: { label: 'Esri Ocean', layers: ['fc-layer-ocean-base', 'fc-layer-ocean-ref'] },
    topo: { label: 'Esri Topo', layers: ['fc-layer-topo-base'] },
    osm: { label: 'OpenStreetMap', layers: ['fc-layer-osm-base'] },
};

export const MARKER_STYLES = {
    cargo: { fill: '#38BDF8', radius: 8, label: 'Running Cargo' },
    delivered: { fill: '#10B981', radius: 7, label: 'Delivered' },
    manifest: { fill: '#0284C7', radius: 8, label: 'Active Manifest' },
    ops_active: { fill: '#10B981', radius: 8, label: 'Officer On Duty' },
    ops_off: { fill: '#F59E0B', radius: 8, label: 'Officer Off Duty' },
    country_operator: { fill: '#818CF8', radius: 11, label: 'Country Operator (ON)' },
    gateway_hub: { fill: '#10B981', radius: 10, label: 'Gateway Hub' },
    provincial_hub: { fill: '#38BDF8', radius: 8, label: 'Provincial Hub' },
    local_hub: { fill: '#818CF8', radius: 7, label: 'Local Hub' },
    pending_hub: { fill: '#F59E0B', radius: 9, label: 'Pending Hub Proposal' },
    inactive_hub: { fill: '#64748B', radius: 7, label: 'Inactive Hub' },
    hub_anchor: { fill: '#0F172A', radius: 9, label: 'Assigned Station Hub' },
};

const GLOBE_SKY_SPEC = {
    'sky-color': '#050811',
    'horizon-color': '#0C4A6E',
    'fog-color': '#050811',
    'fog-ground-blend': 0.5,
    'horizon-fog-blend': 0.8,
    'sky-horizon-blend': 0.65,
    'atmosphere-blend': ['interpolate', ['linear'], ['zoom'], 0, 1, 5, 0.85, 7, 0],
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

function buildGlobeBaseStyle(defaultStyleKey = 'satellite_hybrid') {
    const active = MAP_STYLE_PRESETS[defaultStyleKey] ? defaultStyleKey : 'satellite_hybrid';
    const vis = (key) => (MAP_STYLE_PRESETS[active].layers.includes(key) ? 'visible' : 'none');

    return {
        version: 8,
        projection: { type: 'globe' },
        sky: GLOBE_SKY_SPEC,
        sources: {
            'fc-src-sat-base': { type: 'raster', tiles: [ESRI_TILE_URLS.World_Imagery], tileSize: 256, maxzoom: 18, attribution: 'Tiles &copy; Esri' },
            'fc-src-sat-boundaries': { type: 'raster', tiles: [ESRI_TILE_URLS.World_Boundaries_and_Places], tileSize: 256, maxzoom: 18 },
            'fc-src-sat-transport': { type: 'raster', tiles: [ESRI_TILE_URLS.World_Transportation], tileSize: 256, maxzoom: 18 },
            'fc-src-ocean-base': { type: 'raster', tiles: [ESRI_TILE_URLS.World_Ocean_Base], tileSize: 256, maxzoom: 13, attribution: 'Tiles &copy; Esri Ocean' },
            'fc-src-ocean-ref': { type: 'raster', tiles: [ESRI_TILE_URLS.World_Ocean_Reference], tileSize: 256, maxzoom: 13 },
            'fc-src-topo-base': { type: 'raster', tiles: [ESRI_TILE_URLS.World_Topo_Map], tileSize: 256, maxzoom: 18, attribution: 'Tiles &copy; Esri Topo' },
            'fc-src-osm-base': { type: 'raster', tiles: [ESRI_TILE_URLS.OpenStreetMap], tileSize: 256, maxzoom: 19, attribution: '&copy; OpenStreetMap contributors' },
        },
        layers: [
            { id: 'fc-layer-sat-base', type: 'raster', source: 'fc-src-sat-base', layout: { visibility: vis('fc-layer-sat-base') } },
            { id: 'fc-layer-sat-boundaries', type: 'raster', source: 'fc-src-sat-boundaries', layout: { visibility: vis('fc-layer-sat-boundaries') } },
            { id: 'fc-layer-sat-transport', type: 'raster', source: 'fc-src-sat-transport', layout: { visibility: vis('fc-layer-sat-transport') } },
            { id: 'fc-layer-ocean-base', type: 'raster', source: 'fc-src-ocean-base', layout: { visibility: vis('fc-layer-ocean-base') } },
            { id: 'fc-layer-ocean-ref', type: 'raster', source: 'fc-src-ocean-ref', layout: { visibility: vis('fc-layer-ocean-ref') } },
            { id: 'fc-layer-topo-base', type: 'raster', source: 'fc-src-topo-base', layout: { visibility: vis('fc-layer-topo-base') } },
            { id: 'fc-layer-osm-base', type: 'raster', source: 'fc-src-osm-base', layout: { visibility: vis('fc-layer-osm-base') } },
        ],
    };
}

export function attachLayerSwitcher(map, tileNotice = null, options = {}) {
    let activeKey = MAP_STYLE_PRESETS[options.styleKey] ? options.styleKey : 'satellite_hybrid';
    let tileErrors = 0;
    let fallenBack = false;
    const buttons = [];

    function applyStylePreset(nextKey) {
        if (!MAP_STYLE_PRESETS[nextKey]) {
            return;
        }
        activeKey = nextKey;
        const visibleIds = new Set(MAP_STYLE_PRESETS[nextKey].layers);
        Object.values(MAP_STYLE_PRESETS).forEach((preset) => {
            preset.layers.forEach((layerId) => {
                if (map.getLayer(layerId)) {
                    map.setLayoutProperty(layerId, 'visibility', visibleIds.has(layerId) ? 'visible' : 'none');
                }
            });
        });
        buttons.forEach((btn) => {
            btn.classList.toggle('is-active', btn.dataset.fcStyleKey === nextKey);
        });
    }

    map._fcSetBaseStyle = applyStylePreset;

    map.on('error', (event) => {
        const srcId = event?.sourceId || '';
        if (!srcId.startsWith('fc-src-') || srcId === 'fc-src-osm-base' || fallenBack) {
            return;
        }
        tileErrors += 1;
        if (tileErrors >= 3) {
            fallenBack = true;
            applyStylePreset('osm');
            tileNotice?.classList.remove('d-none');
        }
    });

    map.on('sourcedata', (event) => {
        if (event?.isSourceLoaded && String(event.sourceId || '').startsWith('fc-src-') && event.sourceId !== 'fc-src-osm-base') {
            tileErrors = 0;
            if (!fallenBack) {
                tileNotice?.classList.add('d-none');
            }
        }
    });

    if (options.disableSwitcher === true) {
        return { setStyle: applyStylePreset };
    }

    const control = {
        onAdd() {
            const box = document.createElement('div');
            box.className = 'maplibregl-ctrl fc-style-switcher';
            Object.entries(MAP_STYLE_PRESETS).forEach(([key, preset]) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = `fc-style-switcher-btn${key === activeKey ? ' is-active' : ''}`;
                btn.dataset.fcStyleKey = key;
                btn.textContent = preset.label;
                btn.addEventListener('click', () => {
                    fallenBack = false;
                    tileErrors = 0;
                    tileNotice?.classList.add('d-none');
                    applyStylePreset(key);
                });
                buttons.push(btn);
                box.appendChild(btn);
            });
            return box;
        },
        onRemove() {
            buttons.length = 0;
        },
    };

    map.addControl(control, options.switcherPosition || 'top-right');
    return { setStyle: applyStylePreset };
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

export function createGlobeMap(container, options = {}) {
    const styleKey = options.styleKey || 'satellite_hybrid';
    const map = new maplibregl.Map({
        container,
        style: buildGlobeBaseStyle(styleKey),
        center: options.center || [109.5, 4.2],
        zoom: options.zoom ?? 3.8,
        pitch: options.pitch ?? 18,
        bearing: options.bearing ?? 0,
        interactive: options.interactive !== false,
        scrollZoom: options.interactive !== false && options.scrollZoom !== false,
        attributionControl: options.attributionControl !== false,
    });

    map.on('style.load', () => {
        if (typeof map.setProjection === 'function') {
            map.setProjection({ type: 'globe' });
        }
        if (typeof map.setSky === 'function') {
            map.setSky(GLOBE_SKY_SPEC);
        }
    });

    if (options.hideControls !== true) {
        map.addControl(new maplibregl.NavigationControl({ showCompass: true, visualizePitch: true }), options.navPosition || 'top-right');
    }

    if (options.disableSwitcher !== true) {
        attachLayerSwitcher(map, options.tileNotice || null, options);
    }

    if (options.disableStarfield !== true) {
        attachSpaceStarfield(map, container);
    }
    if (options.disableTrackpadPan !== true) {
        attachTrackpadControls(map, container);
    }

    return map;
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
        attachLayerSwitcher,
    };
}
