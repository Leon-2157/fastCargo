import 'maplibre-gl/dist/maplibre-gl.css';
import { createGlobeMap } from './globe-core.js';

const FALLBACK_HUBS = [
    { code: 'IDJKT', country: 'ID', city: 'Jakarta', name: 'Tanjung Priok Port', coords: [106.8847, -6.105] },
    { code: 'SGSIN', country: 'SG', city: 'Singapore', name: 'Port of Singapore (PSA)', coords: [103.8198, 1.2654] },
];

const FALLBACK_CORRIDORS = [
    { from: FALLBACK_HUBS[0], to: FALLBACK_HUBS[1], mode: 'SEA' },
];

export const ASEAN_CORRIDORS = [...FALLBACK_CORRIDORS];

function parseDatasetJson(raw) {
    if (!raw || typeof raw !== 'string') {
        return [];
    }
    try {
        const parsed = JSON.parse(raw);
        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

function hasValidCoords(coords) {
    return Array.isArray(coords)
        && coords.length === 2
        && Number.isFinite(Number(coords[0]))
        && Number.isFinite(Number(coords[1]))
        && Math.abs(Number(coords[1])) <= 90
        && Math.abs(Number(coords[0])) <= 180;
}

function normalizeHub(raw) {
    if (!raw || typeof raw !== 'object' || !hasValidCoords(raw.coords)) {
        return null;
    }
    return {
        code: String(raw.code || raw.id || ''),
        country: String(raw.country || raw.country_code || ''),
        city: String(raw.city || ''),
        name: String(raw.name || raw.hub || ''),
        coords: [Number(raw.coords[0]), Number(raw.coords[1])],
    };
}

function resolveHubEndpoint(endpoint, lookup) {
    if (typeof endpoint === 'string') {
        return lookup[endpoint] || null;
    }
    return normalizeHub(endpoint);
}

function resolveGlobeData(container, options) {
    const rawHubs = Array.isArray(options.hubs)
        ? options.hubs
        : parseDatasetJson(container.dataset.hubs);
    const parsedHubs = rawHubs.map(normalizeHub).filter(Boolean);
    const hubs = parsedHubs.length > 0 ? parsedHubs : FALLBACK_HUBS;

    const hubLookup = Object.fromEntries(hubs.map((h) => [h.code, h]));
    const rawCorridors = Array.isArray(options.corridors)
        ? options.corridors
        : parseDatasetJson(container.dataset.corridors);

    const parsedCorridors = rawCorridors
        .map((c) => {
            const from = resolveHubEndpoint(c?.from, hubLookup);
            const to = resolveHubEndpoint(c?.to, hubLookup);
            if (!from || !to) return null;
            return {
                from,
                to,
                mode: String(c.mode || 'SEA').toUpperCase(),
            };
        })
        .filter(Boolean);

    const corridors = parsedCorridors.length > 0 ? parsedCorridors : FALLBACK_CORRIDORS;
    ASEAN_CORRIDORS.splice(0, ASEAN_CORRIDORS.length, ...corridors);

    return { hubs, corridors };
}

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

    const { hubs, corridors } = resolveGlobeData(container, options);

    const map = createGlobeMap(container, {
        center: options.center || [109.5, 4.2],
        zoom: options.zoom ?? 2.85,
        pitch: options.pitch ?? 10,
        bearing: options.bearing ?? 0,
        interactive: false,
        scrollZoom: false,
        disableTrackpadPan: true,
        disableSwitcher: true,
        hideControls: true,
        attributionControl: false,
    });

    const corridorFeatures = corridors.map((c) => ({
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

    const hubFeatures = hubs.map((hub) => ({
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
                'line-opacity': 0.26,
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
                'line-opacity': 0.92,
            },
        });

        map.addLayer({
            id: 'fc-landing-hub-halo',
            type: 'circle',
            source: 'fc-landing-hubs',
            paint: {
                'circle-radius': 10,
                'circle-color': '#38BDF8',
                'circle-opacity': 0.25,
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
    });

    const motionPreference = window.matchMedia('(prefers-reduced-motion: reduce)');
    let spinRaf = null;
    let lastTs = 0;
    let visible = false;

    const spinStep = (now) => {
        const dt = Math.max(0, Math.min(80, now - lastTs));
        lastTs = now;
        const center = map.getCenter();
        map.setCenter([center.lng + dt * 0.0045, center.lat]);
        spinRaf = requestAnimationFrame(spinStep);
    };
    const syncSpin = () => {
        if (document.hidden || motionPreference.matches || !visible) {
            if (spinRaf !== null) cancelAnimationFrame(spinRaf);
            spinRaf = null;
        } else if (spinRaf === null) {
            lastTs = performance.now();
            spinRaf = requestAnimationFrame(spinStep);
        }
    };
    const observer = new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
        syncSpin();
    });
    observer.observe(container);
    document.addEventListener('visibilitychange', syncSpin);
    motionPreference.addEventListener('change', syncSpin);
    map.once('remove', () => {
        observer.disconnect();
        document.removeEventListener('visibilitychange', syncSpin);
        motionPreference.removeEventListener('change', syncSpin);
        if (spinRaf !== null) cancelAnimationFrame(spinRaf);
    });

    return {
        map,
        hubs,
        corridors,
        destroy() {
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
