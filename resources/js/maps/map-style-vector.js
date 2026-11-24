const OFM = 'https://tiles.openfreemap.org';
const IMAGERY = 'https://services.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}';
const textFont = ['Noto Sans Regular'];
const label = ['coalesce', ['get', 'name:latin'], ['get', 'name:en'], ['get', 'name'], ''];
const textPaint = { 'text-color': '#f1f5f9', 'text-halo-color': '#111827', 'text-halo-width': 1.2 };

function vectorLayer(id, type, sourceLayer, spec) {
    return { id, type, source: 'fc-vector', 'source-layer': sourceLayer, ...spec };
}

export function buildVectorMapStyle() {
    return {
        version: 8,
        projection: { type: 'mercator' },
        glyphs: OFM + '/fonts/{fontstack}/{range}.pbf',
        sources: {
            'fc-vector': {
                type: 'vector', url: OFM + '/planet',
                attribution: '<a href="https://openfreemap.org">OpenFreeMap</a> &middot; <a href="https://www.openstreetmap.org/copyright">&copy; OpenStreetMap contributors</a>',
            },
        },
        layers: [
            { id: 'fc-ocean-fill', type: 'background', paint: { 'background-color': '#0b1929' } },
            vectorLayer('fc-vector-land', 'fill', 'landcover', { paint: { 'fill-color': '#111e30' } }),
            vectorLayer('fc-vector-landuse', 'fill', 'landuse', { paint: { 'fill-color': '#142236' } }),
            vectorLayer('fc-vector-park', 'fill', 'park', { paint: { 'fill-color': '#112829' } }),
            vectorLayer('fc-vector-water', 'fill', 'water', {
                paint: { 'fill-color': '#091b2e' },
            }),
            vectorLayer('fc-vector-waterway', 'line', 'waterway', { paint: { 'line-color': '#21415c' } }),
            vectorLayer('fc-vector-boundary', 'line', 'boundary', {
                filter: ['<=', ['get', 'admin_level'], 4],
                paint: { 'line-color': '#64748b', 'line-opacity': 0.5, 'line-width': 0.75 },
            }),
            vectorLayer('fc-vector-buildings', 'fill', 'building', { minzoom: 14, paint: { 'fill-color': '#1c2b42' } }),
            vectorLayer('fc-vector-roads', 'line', 'transportation', {
                minzoom: 6,
                filter: ['in', ['get', 'class'], ['literal', ['motorway', 'trunk', 'primary', 'secondary', 'tertiary', 'minor', 'service']]],
                paint: {
                    'line-color': '#fcd58f', 'line-opacity': 0.55,
                    'line-width': ['interpolate', ['linear'], ['zoom'], 6, 0.35, 12, 1.6, 17, 3.5],
                },
            }),
            vectorLayer('fc-vector-streets', 'symbol', 'transportation_name', {
                minzoom: 12,
                layout: { 'text-field': label, 'text-font': textFont, 'text-size': 11, 'symbol-placement': 'line', 'text-rotation-alignment': 'viewport' },
                paint: textPaint,
            }),
            vectorLayer('fc-vector-places', 'symbol', 'place', {
                minzoom: 4,
                filter: ['match', ['get', 'class'], ['city', 'town', 'state', 'village', 'suburb'], true, false],
                layout: {
                    'text-field': label, 'text-font': textFont, 'text-rotation-alignment': 'viewport',
                    'text-size': ['interpolate', ['linear'], ['zoom'], 4, 10, 12, 15],
                    'symbol-sort-key': ['coalesce', ['get', 'rank'], 20],
                },
                paint: textPaint,
            }),
        ],
    };
}

export function toggleSatelliteBasemap(map, enabled) {
    if (enabled && !map.getSource('fc-imagery')) {
        map.addSource('fc-imagery', {
            type: 'raster', tiles: [IMAGERY], tileSize: 256, maxzoom: 18,
            attribution: 'Imagery &copy; Esri',
        });
        map.addLayer({ id: 'fc-imagery', type: 'raster', source: 'fc-imagery' }, 'fc-vector-boundary');
    }
    if (map.getLayer('fc-imagery')) map.setLayoutProperty('fc-imagery', 'visibility', enabled ? 'visible' : 'none');
    for (const id of ['fc-vector-land', 'fc-vector-landuse', 'fc-vector-park', 'fc-vector-water']) {
        if (map.getLayer(id)) map.setLayoutProperty(id, 'visibility', enabled ? 'none' : 'visible');
    }
}
