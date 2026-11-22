import maplibregl from 'maplibre-gl';
import { createGlobeMap, escapeHtml } from './globe-core.js';

const ASEAN_HUBS = [
    { code: 'IDJKT', country: 'ID', city: 'Jakarta', name: 'Tanjung Priok Gateway', coords: [106.885, -6.102] },
    { code: 'SGSIN', country: 'SG', city: 'Singapore', name: 'PSA Tuas Mega Port', coords: [103.635, 1.264] },
    { code: 'MYPKG', country: 'MY', city: 'Port Klang', name: 'Westports Maritime Hub', coords: [101.398, 3.002] },
    { code: 'THBKK', country: 'TH', city: 'Bangkok', name: 'Laem Chabang Port', coords: [100.882, 13.083] },
    { code: 'VNSGN', country: 'VN', city: 'Ho Chi Minh', name: 'Cat Lai Terminal', coords: [106.793, 10.761] },
    { code: 'PHMNL', country: 'PH', city: 'Manila', name: 'Manila International Port', coords: [120.955, 14.599] },
    { code: 'MMRGN', country: 'MM', city: 'Yangon', name: 'Thilawa Port Terminal', coords: [96.265, 16.678] },
    { code: 'KHPNH', country: 'KH', city: 'Phnom Penh', name: 'Phnom Penh Autonomous Port', coords: [104.917, 11.588] },
    { code: 'LAVTE', country: 'LA', city: 'Vientiane', name: 'Thanaleng Dry Port', coords: [102.633, 17.886] },
    { code: 'BNBWN', country: 'BN', city: 'Bandar Seri Begawan', name: 'Muara Deepwater Port', coords: [115.072, 5.028] },
];

const CORRIDOR_PAIRS = [
    ['IDJKT', 'SGSIN', 'SEA'],
    ['SGSIN', 'MYPKG', 'SEA'],
    ['MYPKG', 'THBKK', 'TRUCK'],
    ['THBKK', 'KHPNH', 'TRUCK'],
    ['THBKK', 'LAVTE', 'TRUCK'],
    ['THBKK', 'MMRGN', 'AIR'],
    ['SGSIN', 'VNSGN', 'SEA'],
    ['VNSGN', 'PHMNL', 'AIR'],
    ['SGSIN', 'BNBWN', 'SEA'],
    ['BNBWN', 'PHMNL', 'SEA'],
];

const HUB_LOOKUP = Object.fromEntries(ASEAN_HUBS.map((h) => [h.code, h]));

export const ASEAN_CORRIDORS = CORRIDOR_PAIRS.map(([fromCode, toCode, mode]) => ({
    from: HUB_LOOKUP[fromCode],
    to: HUB_LOOKUP[toCode],
    mode,
}));

function buildArcCoordinates(fromCoords, toCoords, steps = 28) {
    const coords = [];
    for (let i = 0; i <= steps; i += 1) {
        const t = i / steps;
        coords.push([
            fromCoords[0] + (toCoords[0] - fromCoords[0]) * t,
            fromCoords[1] + (toCoords[1] - fromCoords[1]) * t,
        ]);
    }
    return coords;
}

export function initLandingGlobe(options = {}) {
    const container = options.container ||
        document.querySelector('[data-landing-globe]') ||
        document.getElementById('landingGlobeMap');

    if (!container || container.dataset.fcGlobeInit === '1') {
        return null;
    }
    container.dataset.fcGlobeInit = '1';

    const map = createGlobeMap(container, {
        center: options.center || [109.5, 4.2],
        zoom: options.zoom ?? 3.1,
        pitch: options.pitch ?? 24,
        bearing: options.bearing ?? -8,
        scrollZoom: options.scrollZoom ?? false,
        disableSwitcher: options.disableSwitcher ?? true,
        hideControls: options.hideControls ?? true,
        attributionControl: false,
    });

    const corridorFeatures = ASEAN_CORRIDORS.map((c) => ({
        type: 'Feature',
        properties: {
            mode: c.mode,
            route: `${c.from.code} -> ${c.to.code}`,
        },
        geometry: {
            type: 'LineString',
            coordinates: buildArcCoordinates(c.from.coords, c.to.coords),
        },
    }));

    const hubFeatures = ASEAN_HUBS.map((hub) => ({
        type: 'Feature',
        properties: hub,
        geometry: { type: 'Point', coordinates: hub.coords },
    }));

    map.on('load', () => {
        map.addSource('fc-landing-corridors', {
            type: 'geojson',
            data: { type: 'FeatureCollection', features: corridorFeatures },
        });
        map.addSource('fc-landing-hubs', {
            type: 'geojson',
            data: { type: 'FeatureCollection', features: hubFeatures },
        });

        map.addLayer({
            id: 'fc-landing-corridors-glow',
            type: 'line',
            source: 'fc-landing-corridors',
            paint: {
                'line-color': ['match', ['get', 'mode'], 'AIR', '#818CF8', 'TRUCK', '#F59E0B', '#38BDF8'],
                'line-width': 6,
                'line-opacity': 0.22,
                'line-blur': 3,
            },
        });

        map.addLayer({
            id: 'fc-landing-corridors-core',
            type: 'line',
            source: 'fc-landing-corridors',
            paint: {
                'line-color': ['match', ['get', 'mode'], 'AIR', '#818CF8', 'TRUCK', '#F59E0B', '#38BDF8'],
                'line-width': 2,
                'line-opacity': 0.9,
            },
        });

        map.addLayer({
            id: 'fc-landing-hub-halo',
            type: 'circle',
            source: 'fc-landing-hubs',
            paint: {
                'circle-radius': 10,
                'circle-color': '#38BDF8',
                'circle-opacity': 0.22,
            },
        });

        map.addLayer({
            id: 'fc-landing-hub-dots',
            type: 'circle',
            source: 'fc-landing-hubs',
            paint: {
                'circle-radius': 5,
                'circle-color': '#10B981',
                'circle-stroke-width': 2,
                'circle-stroke-color': '#F8FAFC',
            },
        });

        map.on('click', 'fc-landing-hub-dots', (ev) => {
            const feat = ev.features?.[0];
            if (!feat) return;
            const p = feat.properties || {};
            new maplibregl.Popup({ offset: 12 })
                .setLngLat(feat.geometry.coordinates)
                .setHTML(
                    `<div class="fc-map-popup">` +
                    `<div style="font-weight:700;color:#38BDF8;">${escapeHtml(p.code)} &middot; ${escapeHtml(p.country)}</div>` +
                    `<div style="font-size:12px;color:#F8FAFC;">${escapeHtml(p.name)}</div>` +
                    `<div style="font-size:11px;color:#94A3B8;">${escapeHtml(p.city)}</div>` +
                    `</div>`
                )
                .addTo(map);
        });

        map.on('mouseenter', 'fc-landing-hub-dots', () => { map.getCanvas().style.cursor = 'pointer'; });
        map.on('mouseleave', 'fc-landing-hub-dots', () => { map.getCanvas().style.cursor = ''; });
    });

    const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches;
    let userInteracting = false;
    let resumeTimer = null;
    let spinRaf = null;
    let lastTs = performance.now();

    const spinStep = (now) => {
        const dt = Math.min(80, now - lastTs);
        lastTs = now;
        if (!userInteracting && !reducedMotion && document.visibilityState !== 'hidden') {
            const c = map.getCenter();
            map.setCenter([c.lng + dt * 0.0045, c.lat]);
        }
        spinRaf = requestAnimationFrame(spinStep);
    };

    const pauseSpin = () => {
        userInteracting = true;
        if (resumeTimer) clearTimeout(resumeTimer);
    };

    const scheduleResume = () => {
        if (resumeTimer) clearTimeout(resumeTimer);
        resumeTimer = setTimeout(() => { userInteracting = false; }, 3000);
    };

    map.on('mousedown', pauseSpin);
    map.on('touchstart', pauseSpin);
    map.on('wheel', pauseSpin);
    map.on('dragstart', pauseSpin);
    map.on('mouseup', scheduleResume);
    map.on('touchend', scheduleResume);
    map.on('moveend', () => { if (userInteracting) scheduleResume(); });

    if (!reducedMotion) {
        spinRaf = requestAnimationFrame(spinStep);
    }

    return {
        map,
        hubs: ASEAN_HUBS,
        corridors: ASEAN_CORRIDORS,
        destroy() {
            if (spinRaf) cancelAnimationFrame(spinRaf);
            if (resumeTimer) clearTimeout(resumeTimer);
            delete container.dataset.fcGlobeInit;
            map.remove();
        },
    };
}

if (typeof window !== 'undefined') {
    window.FastCargoLandingGlobe = {
        init: initLandingGlobe,
        ASEAN_CORRIDORS,
    };
}
