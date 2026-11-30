import maplibregl from 'maplibre-gl';
import { attachSpaceStarfield } from './globe-space-controls.js';

export const ESRI_TILE_URLS = {
    World_Imagery: 'https://services.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
    World_Boundaries_and_Places: 'https://services.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}',
    World_Transportation: 'https://services.arcgisonline.com/ArcGIS/rest/services/Reference/World_Transportation/MapServer/tile/{z}/{y}/{x}',
};

export const GLOBE_SKY_SPEC = {
    'sky-color': '#050811',
    'horizon-color': '#0C4A6E',
    'fog-color': '#050811',
    'fog-ground-blend': 0.5,
    'horizon-fog-blend': 0.8,
    'sky-horizon-blend': 0.65,
    'atmosphere-blend': ['interpolate', ['linear'], ['zoom'], 0, 1, 5, 0.85, 7, 0],
};

function buildLandingGlobeStyle() {
    return {
        version: 8,
        projection: { type: 'globe' },
        sky: GLOBE_SKY_SPEC,
        sources: {
            'fc-src-sat-base': { type: 'raster', tiles: [ESRI_TILE_URLS.World_Imagery], tileSize: 256, maxzoom: 18, attribution: 'Tiles &copy; Esri' },
            'fc-src-sat-boundaries': { type: 'raster', tiles: [ESRI_TILE_URLS.World_Boundaries_and_Places], tileSize: 256, maxzoom: 18 },
            'fc-src-sat-transport': { type: 'raster', tiles: [ESRI_TILE_URLS.World_Transportation], tileSize: 256, maxzoom: 18 },
        },
        layers: [
            { id: 'fc-layer-sat-base', type: 'raster', source: 'fc-src-sat-base' },
            { id: 'fc-layer-sat-boundaries', type: 'raster', source: 'fc-src-sat-boundaries' },
            { id: 'fc-layer-sat-transport', type: 'raster', source: 'fc-src-sat-transport' },
        ],
    };
}

export function createAmbientGlobeMap(container, options = {}) {
    const map = new maplibregl.Map({
        container,
        style: buildLandingGlobeStyle(),
        center: options.center || [109.5, 4.2],
        zoom: options.zoom ?? 3.8,
        pitch: options.pitch ?? 18,
        bearing: options.bearing ?? 0,
        interactive: options.interactive !== false,
        scrollZoom: options.interactive !== false && options.scrollZoom !== false,
        attributionControl: options.attributionControl !== false,
    });

    map.on('style.load', () => {
        if (typeof map.setProjection === 'function') map.setProjection({ type: 'globe' });
        if (typeof map.setSky === 'function') map.setSky(GLOBE_SKY_SPEC);
    });

    if (options.disableStarfield !== true) {
        attachSpaceStarfield(map, container);
    }

    return map;
}
