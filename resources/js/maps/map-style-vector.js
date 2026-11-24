const GOOGLE_SHARDS = ['mt0', 'mt1', 'mt2', 'mt3'];
const ESRI_SAT = 'https://services.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}';
const OSM_ROAD = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';

function currentMapLang() {
    if (typeof document !== 'undefined' && document.documentElement?.lang?.startsWith('id')) return 'id';
    return 'en';
}

function googleTileUrls(layer, lang = currentMapLang()) {
    return GOOGLE_SHARDS.map((host) => `https://${host}.google.com/vt/lyrs=${layer}&hl=${lang}&scale=2&x={x}&y={y}&z={z}`);
}

function insertRasterBeforeOverlay(map, id, source) {
    if (map.getLayer(id)) return;
    const before = map.getStyle?.()?.layers?.find((layer) => layer.id.startsWith('fc-service-')
        || layer.id.startsWith('fc-cockpit-') || layer.id.startsWith('fc-live-')
        || layer.id.startsWith('fc-fleet-') || layer.id.startsWith('fc-wizard-'))?.id;
    map.addLayer({ id, type: 'raster', source }, before);
}

const basemapState = new WeakMap();

export function buildVectorMapStyle(lang = currentMapLang()) {
    return {
        version: 8,
        projection: { type: 'mercator' },
        glyphs: '/data/glyphs/noto-sans-regular/{range}.pbf',
        sources: {
            'fc-google-hybrid': {
                type: 'raster',
                tiles: googleTileUrls('y', lang),
                tileSize: 256,
                maxzoom: 20,
                attribution: 'Map data &copy; Google',
            },
        },
        layers: [
            { id: 'fc-ocean-fill', type: 'background', paint: { 'background-color': '#0b1929' } },
            { id: 'fc-google-hybrid', type: 'raster', source: 'fc-google-hybrid' },
        ],
    };
}

function ensureRoadmapLayer(map, state) {
    const id = state.roadmapFallback ? 'fc-fallback-road' : 'fc-google-roadmap';
    if (!map.getSource(id)) {
        map.addSource(id, state.roadmapFallback
            ? { type: 'raster', tiles: [OSM_ROAD], tileSize: 256, maxzoom: 19, attribution: '&copy; OpenStreetMap contributors' }
            : { type: 'raster', tiles: googleTileUrls('m'), tileSize: 256, maxzoom: 20, attribution: 'Map data &copy; Google' });
    }
    insertRasterBeforeOverlay(map, id, id);
    return id;
}

function ensureSatelliteFallback(map) {
    if (!map.getSource('fc-fallback-sat')) {
        map.addSource('fc-fallback-sat', {
            type: 'raster', tiles: [ESRI_SAT], tileSize: 256, maxzoom: 18, attribution: 'Imagery &copy; Esri',
        });
    }
    insertRasterBeforeOverlay(map, 'fc-fallback-sat', 'fc-fallback-sat');
}

export function toggleSatelliteBasemap(map, satelliteEnabled) {
    const state = basemapState.get(map) || { mode: 'satellite', satErrors: 0, roadErrors: 0, satFallback: false, roadmapFallback: false };
    state.mode = satelliteEnabled ? 'satellite' : 'roadmap';
    basemapState.set(map, state);

    const activeSat = state.satFallback ? 'fc-fallback-sat' : 'fc-google-hybrid';
    if (satelliteEnabled && state.satFallback) ensureSatelliteFallback(map);
    const activeRoad = satelliteEnabled ? null : ensureRoadmapLayer(map, state);

    for (const id of ['fc-google-hybrid', 'fc-fallback-sat', 'fc-google-roadmap', 'fc-fallback-road']) {
        if (!map.getLayer(id)) continue;
        const visible = satelliteEnabled ? id === activeSat : id === activeRoad;
        map.setLayoutProperty(id, 'visibility', visible ? 'visible' : 'none');
    }
}

export function attachTileFallback(map) {
    const state = { mode: 'satellite', satErrors: 0, roadErrors: 0, satFallback: false, roadmapFallback: false };
    basemapState.set(map, state);

    map.on?.('error', (event) => {
        const src = event?.sourceId;
        if (src === 'fc-google-hybrid' && !state.satFallback) {
            state.satErrors += 1;
            if (state.satErrors >= 3) {
                state.satFallback = true;
                ensureSatelliteFallback(map);
                if (state.mode === 'satellite') toggleSatelliteBasemap(map, true);
            }
        } else if (src === 'fc-google-roadmap' && !state.roadmapFallback) {
            state.roadErrors += 1;
            if (state.roadErrors >= 3) {
                state.roadmapFallback = true;
                if (state.mode === 'roadmap') toggleSatelliteBasemap(map, false);
            }
        }
    });
}
