import maplibregl from 'maplibre-gl';
import { currentLocale, t } from '../ui/i18n.js';

const countryId = 'fc-service-countries';
const labelId = 'fc-service-labels';
const maskId = 'fc-service-mask';
const symbolId = 'fc-service-symbols';
let dataPromise;

function loadCountries() {
    dataPromise ??= fetch('/data/world-countries.geojson')
        .then((response) => {
            if (!response.ok) throw new Error(t('maps.geofence.boundaries_unavailable', 'Country boundaries unavailable'));
            return response.json();
        })
        .catch((error) => {
            dataPromise = null;
            throw error;
        });
    return dataPromise;
}

function drawIcon(state) {
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 48;
    const ctx = canvas.getContext('2d');
    ctx.lineWidth = 3.5;
    ctx.lineJoin = 'round';
    ctx.lineCap = 'round';
    ctx.beginPath();
    if (state === 'SUSPENDED') {
        ctx.moveTo(24, 5);
        ctx.lineTo(43, 39);
        ctx.lineTo(5, 39);
        ctx.closePath();
        ctx.fillStyle = '#713f12';
        ctx.strokeStyle = '#fde68a';
        ctx.fill();
        ctx.stroke();
        ctx.beginPath();
        ctx.moveTo(24, 17);
        ctx.lineTo(24, 26);
        ctx.moveTo(24, 32);
        ctx.lineTo(24, 33);
        ctx.stroke();
    } else {
        ctx.strokeStyle = '#e2e8f0';
        ctx.arc(24, 19, 8, Math.PI, 0);
        ctx.stroke();
        ctx.fillStyle = '#0f172a';
        ctx.fillRect(11, 20, 26, 20);
        ctx.strokeRect(11, 20, 26, 20);
    }
    return ctx.getImageData(0, 0, 48, 48);
}

const activePopups = new WeakMap();

export function openCountryStatusPopup(map, coordinate, { name, state, message }) {
    activePopups.get(map)?.remove();
    const box = document.createElement('div');
    box.className = 'fc-map-popup';
    const title = document.createElement('strong');
    title.textContent = name || t('maps.geofence.shipping_location', 'Shipping location');
    const text = document.createElement('p');
    text.className = state === 'SUSPENDED' ? 'text-amber-200' : 'text-slate-200';
    text.textContent = message;
    box.append(title, text);
    const popup = new maplibregl.Popup({ closeButton: true, closeOnClick: false }).setLngLat(coordinate).setDOMContent(box).addTo(map);
    activePopups.set(map, popup);
    return popup;
}

export function queryBlockedCountryFeature(map, point) {
    const layers = [symbolId, maskId].filter((id) => map.getLayer(id));
    if (!layers.length) return null;
    return map.queryRenderedFeatures(point, { layers }).find((entry) => entry.properties?.state !== 'ACTIVE') || null;
}

export function attachCountryGeofenceLayer(map) {
    let removed = false;
    const isIndonesian = currentLocale() === 'id';
    const states = window.__fcCountryStates || {
        active: ['ID', 'SG', 'MY', 'TH', 'VN', 'PH', 'MM', 'KH', 'LA', 'BN'],
    };
    const active = new Set(states.active);
    const suspended = new Set(states.suspended);

    map.once('remove', () => { removed = true; activePopups.get(map)?.remove(); });
    map.on('style.load', async () => {
        let data;
        try {
            data = await loadCountries();
        } catch {
            return;
        }
        if (removed || !map.getStyle() || map.getSource(countryId)) return;
        const features = data.features.map((feature) => {
            const props = feature.properties;
            const code = props.iso_a2;
            return {
                ...feature,
                properties: {
                    ...props,
                    name: states.names?.[code] || (isIndonesian ? props.name_id : props.name_en),
                    state: active.has(code) ? 'ACTIVE' : suspended.has(code) ? 'SUSPENDED' : 'LOCKED',
                },
            };
        });
        map.addSource(countryId, { type: 'geojson', data: { type: 'FeatureCollection', features }, tolerance: 0.2 });
        map.addSource(labelId, {
            type: 'geojson',
            data: {
                type: 'FeatureCollection',
                features: features.map(({ properties }) => ({
                    type: 'Feature', properties,
                    geometry: { type: 'Point', coordinates: [properties.label_lng, properties.label_lat] },
                })),
            },
        });
        const anchor = map.getStyle().layers.find((layer) => layer.id.startsWith('fc-cockpit-')
            || layer.id.startsWith('fc-live-') || layer.id.startsWith('fc-fleet-') || layer.id.startsWith('fc-wizard-'))?.id;
        map.addLayer({
            id: maskId, type: 'fill', source: countryId,
            paint: {
                'fill-color': ['match', ['get', 'state'], 'SUSPENDED', 'rgba(245,158,11,0.34)', 'LOCKED', 'rgba(15,23,42,0.58)', 'rgba(0,0,0,0)'],
            },
        }, anchor);
        for (const [state, color, opacity] of [['ACTIVE', '#38bdf8', 0.45], ['LOCKED', '#94a3b8', 0.25], ['SUSPENDED', '#fbbf24', 0.8]]) {
            map.addLayer({
                id: 'fc-country-border-' + state.toLowerCase(), type: 'line', source: countryId, filter: ['==', ['get', 'state'], state],
                paint: { 'line-color': color, 'line-opacity': opacity, 'line-width': 1, ...(state === 'SUSPENDED' ? { 'line-dasharray': [3, 2] } : {}) },
            }, anchor);
        }
        for (const state of ['LOCKED', 'SUSPENDED']) {
            map.addImage('fc-country-' + state, drawIcon(state), { pixelRatio: 2 });
        }
        const visibleByRank = (lockedMax, unlockedMax = 250) => [
            'case',
            ['==', ['get', 'iso_a2'], 'AQ'], false,
            ['==', ['get', 'state'], 'LOCKED'], ['<=', ['get', 'area_rank'], lockedMax],
            ['<=', ['get', 'area_rank'], unlockedMax],
        ];
        // Render only lock/warning icons here; Google Hybrid tiles already draw native country names.
        map.addLayer({
            id: symbolId, type: 'symbol', source: labelId,
            filter: ['step', ['zoom'], visibleByRank(95, 130), 3.5, visibleByRank(140), 5.5, visibleByRank(190), 7.5, visibleByRank(250)],
            layout: {
                'symbol-sort-key': ['get', 'area_rank'],
                'icon-image': ['match', ['get', 'state'], 'ACTIVE', '', ['concat', 'fc-country-', ['get', 'state']]],
                'icon-allow-overlap': false,
                'icon-optional': true,
            },
        }, anchor);
    });

    map.on('click', (event) => {
        const feature = queryBlockedCountryFeature(map, event.point);
        if (!feature) {
            activePopups.get(map)?.remove();
            return;
        }
        const { state, name } = feature.properties;
        const message = state === 'SUSPENDED'
            ? t('maps.geofence.suspended', 'Temporarily suspended')
            : t('maps.geofence.not_active', 'Service not yet active');
        openCountryStatusPopup(map, event.lngLat, { name, state, message });
    });
}
