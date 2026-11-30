import maplibregl from 'maplibre-gl';
import { escapeHtml } from './globe-core.js';
import { t } from '../ui/i18n.js';

const ROUTE_SRC = 'fc-wizard-route-src';
const HUB_SRC = 'fc-wizard-hub-src';
const MODE_STYLES = [
    ['fc-wizard-sea', 'SEA', '#38BDF8', null],
    ['fc-wizard-air', 'AIR', '#818CF8', [2, 3]],
    ['fc-wizard-truck', 'TRUCK', '#F59E0B', [4, 3]],
];

function buildArcCoords(fromLatLng, toLatLng, steps = 20) {
    const [lat1, lng1, lat2, lng2] = [Number(fromLatLng[0]), Number(fromLatLng[1]), Number(toLatLng[0]), Number(toLatLng[1])];
    const coords = [];
    for (let i = 0; i <= steps; i += 1) {
        const t = i / steps;
        coords.push([lng1 + (lng2 - lng1) * t, lat1 + (lat2 - lat1) * t]);
    }
    return coords;
}

export function drawWizardPreview(map, payload, bounds, pointCount, layersReady) {
    const routeFeatures = (payload.segments || []).filter((s) => (Array.isArray(s?.coordinates) && s.coordinates.length >= 2) || (Array.isArray(s?.from) && Array.isArray(s?.to))).map((seg) => {
        const coords = Array.isArray(seg.coordinates) && seg.coordinates.length >= 2 ? seg.coordinates : buildArcCoords(seg.from, seg.to);
        coords.forEach((c) => { bounds.extend(c); pointCount += 1; });
        return { type: 'Feature', properties: { mode: String(seg.mode || 'SEA').toUpperCase() }, geometry: { type: 'LineString', coordinates: coords } };
    });

    const hubFeatures = (payload.points || []).filter((pt) => pt.kind === 'hub' && Number.isFinite(Number(pt.lat)) && Number.isFinite(Number(pt.lng))).map((pt) => {
        const lngLat = [Number(pt.lng), Number(pt.lat)];
        bounds.extend(lngLat);
        pointCount += 1;
        return { type: 'Feature', properties: { color: pt.color || '#38BDF8', label: pt.label || t('maps.wizard.transit_hub', 'Transit Hub') }, geometry: { type: 'Point', coordinates: lngLat } };
    });

    if (layersReady) {
        map.getSource(ROUTE_SRC)?.setData({ type: 'FeatureCollection', features: routeFeatures });
        map.getSource(HUB_SRC)?.setData({ type: 'FeatureCollection', features: hubFeatures });
    }

    if (pointCount >= 2 && !bounds.isEmpty()) map.fitBounds(bounds, { padding: 36, maxZoom: 9, duration: 500 });
    else if (pointCount === 1 && !bounds.isEmpty()) map.flyTo({ center: bounds.getCenter(), zoom: 10.5, pitch: 0 });
    else map.jumpTo({ center: [108.0, 1.5], zoom: 3.8, pitch: 0 });
    setTimeout(() => map.resize(), 150);
}

export function mountWizardLayers(map) {
    map.addSource(ROUTE_SRC, { type: 'geojson', data: { type: 'FeatureCollection', features: [] } });
    map.addSource(HUB_SRC, { type: 'geojson', data: { type: 'FeatureCollection', features: [] } });
    MODE_STYLES.forEach(([id, mode, color, dash]) => {
        const paint = { 'line-color': color, 'line-width': 3.2, 'line-opacity': 0.9 };
        if (dash) paint['line-dasharray'] = dash;
        map.addLayer({ id, type: 'line', source: ROUTE_SRC, filter: ['==', ['get', 'mode'], mode], paint });
    });
    map.addLayer({ id: 'fc-wizard-hubs', type: 'circle', source: HUB_SRC, paint: { 'circle-radius': 6, 'circle-color': ['get', 'color'], 'circle-stroke-width': 2, 'circle-stroke-color': '#F8FAFC' } });
    map.on('click', 'fc-wizard-hubs', (ev) => {
        const feat = ev.features?.[0];
        if (feat) new maplibregl.Popup({ offset: 10 }).setLngLat(feat.geometry.coordinates).setHTML(`<strong>${escapeHtml(feat.properties?.label || t('maps.wizard.transit_hub', 'Transit Hub'))}</strong>`).addTo(map);
    });
}
