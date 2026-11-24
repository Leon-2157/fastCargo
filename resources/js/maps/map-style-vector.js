const OFM = 'https://tiles.openfreemap.org';
const IMAGERY = 'https://services.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}';
const textFont = ['Noto Sans Regular'];
const label = ['coalesce', ['get', 'name:latin'], ['get', 'name:en'], ['get', 'name'], ''];
const textPaint = { 'text-color': '#f1f5f9', 'text-halo-color': '#111827', 'text-halo-width': 1.2 };

function vectorLayer(id, type, sourceLayer, spec) {
    return { id, type, source: 'fc-vector', 'source-layer': sourceLayer, ...spec };
}

export function buildVectorMapStyle(projection) {
    return {
        version: 8,
        projection: { type: projection },
        glyphs: OFM + '/fonts/{fontstack}/{range}.pbf',
        sources: {
            'fc-imagery': {
                type: 'raster', tiles: [IMAGERY], tileSize: 256, maxzoom: 18,
                attribution: 'Imagery &copy; Esri',
            },
            'fc-vector': {
                type: 'vector', url: OFM + '/planet',
                attribution: '<a href="https://openfreemap.org">OpenFreeMap</a> &middot; <a href="https://www.openstreetmap.org/copyright">&copy; OpenStreetMap contributors</a>',
            },
        },
        layers: [
            { id: 'fc-ocean-fill', type: 'background', paint: { 'background-color': '#12283b' } },
            { id: 'fc-imagery', type: 'raster', source: 'fc-imagery' },
            vectorLayer('fc-vector-water', 'fill', 'water', {
                paint: { 'fill-color': '#0e3550', 'fill-opacity': 0.16 },
            }),
            vectorLayer('fc-vector-boundary', 'line', 'boundary', {
                filter: ['<=', ['get', 'admin_level'], 4],
                paint: { 'line-color': '#cbd5e1', 'line-opacity': 0.5, 'line-width': 0.75 },
            }),
            vectorLayer('fc-vector-roads', 'line', 'transportation', {
                minzoom: 6,
                filter: ['in', ['get', 'class'], ['literal', ['motorway', 'trunk', 'primary', 'secondary']]],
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
                filter: ['match', ['get', 'class'], ['city', 'town', 'state', 'village'], true, false],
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
