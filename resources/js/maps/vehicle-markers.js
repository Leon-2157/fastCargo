import maplibregl from 'maplibre-gl';

const DEFAULT_HEADING = 0;

export function normalizeMode(mode) {
    const normalized = String(mode || '').toUpperCase();
    if (normalized === 'AIR' || normalized === 'TRUCK' || normalized === 'SEA') {
        return normalized;
    }
    return 'SEA';
}

export function buildVehicleSvg(rawMode) {
    const mode = normalizeMode(rawMode);

    if (mode === 'AIR') {
        return {
            mode,
            color: '#818CF8',
            size: [36, 36],
            svg: '<svg viewBox="0 0 60 60" width="32" height="32" xmlns="http://www.w3.org/2000/svg" style="filter:drop-shadow(0 3px 6px rgba(2,6,23,0.65));">' +
                '<path d="M30 4 L34 22 L54 34 L54 40 L34 31 L34 46 L42 52 L42 56 L30 52 L18 56 L18 52 L26 46 L26 31 L6 40 L6 34 L26 22 Z" fill="#6366F1" stroke="#F8FAFC" stroke-width="2"/>' +
                '</svg>',
        };
    }

    if (mode === 'TRUCK') {
        return {
            mode,
            color: '#F59E0B',
            size: [32, 46],
            svg: '<svg viewBox="0 0 36 56" width="24" height="38" xmlns="http://www.w3.org/2000/svg" style="filter:drop-shadow(0 3px 6px rgba(2,6,23,0.6));">' +
                '<rect x="7" y="4" width="22" height="14" rx="4" fill="#D97706" stroke="#F8FAFC" stroke-width="2"/>' +
                '<rect x="10" y="6" width="16" height="5" rx="1.5" fill="#FEF3C7"/>' +
                '<rect x="6" y="20" width="24" height="30" rx="3" fill="#0F172A" stroke="#F59E0B" stroke-width="2"/>' +
                '<rect x="9" y="24" width="18" height="22" rx="1.5" fill="#1E293B"/>' +
                '<circle cx="11" cy="7" r="1.5" fill="#FDE68A"/>' +
                '<circle cx="25" cy="7" r="1.5" fill="#FDE68A"/>' +
                '</svg>',
        };
    }

    return {
        mode: 'SEA',
        color: '#38BDF8',
        size: [32, 54],
        svg: '<svg viewBox="0 0 40 70" width="28" height="48" xmlns="http://www.w3.org/2000/svg" style="filter:drop-shadow(0 3px 8px rgba(2,6,23,0.7));">' +
            '<path d="M 20 2 C 12 12, 6 25, 6 48 C 6 62, 12 68, 20 68 C 28 68, 34 62, 34 48 C 34 25, 28 12, 20 2 Z" fill="#0F172A" stroke="#38BDF8" stroke-width="2"/>' +
            '<path d="M 20 6 C 14 15, 9 26, 9 46 C 9 58, 14 64, 20 64 C 26 64, 31 58, 31 46 C 31 26, 26 15, 20 6 Z" fill="#1E293B"/>' +
            '<rect x="12" y="22" width="7" height="6" fill="#0284C7" rx="1"/>' +
            '<rect x="21" y="22" width="7" height="6" fill="#F43F5E" rx="1"/>' +
            '<rect x="12" y="30" width="7" height="6" fill="#F59E0B" rx="1"/>' +
            '<rect x="21" y="30" width="7" height="6" fill="#10B981" rx="1"/>' +
            '<polygon points="14,48 26,48 24,56 16,56" fill="#F8FAFC" stroke="#94A3B8" stroke-width="1"/>' +
            '<polygon points="20,8 17,14 23,14" fill="#38BDF8"/>' +
            '</svg>',
    };
}

export function createIcon(rawMode, heading = DEFAULT_HEADING) {
    const spec = buildVehicleSvg(rawMode);
    const angle = Number.isFinite(Number(heading)) ? Number(heading) : DEFAULT_HEADING;

    const root = document.createElement('div');
    root.className = 'fc-vehicle-marker';
    root.style.width = `${spec.size[0]}px`;
    root.style.height = `${spec.size[1]}px`;

    const rotator = document.createElement('div');
    rotator.className = 'fc-vehicle-rotator';
    rotator.style.width = `${spec.size[0]}px`;
    rotator.style.height = `${spec.size[1]}px`;
    rotator.style.transform = `rotate(${angle}deg)`;
    rotator.innerHTML =
        `<span style="position:absolute;width:28px;height:28px;border-radius:9999px;border:2px solid ${spec.color};opacity:0.45;"></span>` +
        spec.svg;

    root.appendChild(rotator);

    return {
        element: root,
        size: spec.size,
        mode: spec.mode,
        color: spec.color,
    };
}

export function createVehicleMarker(map, lngLat, rawMode, heading = DEFAULT_HEADING, options = {}) {
    const icon = createIcon(rawMode, 0);
    const marker = new maplibregl.Marker({
        element: icon.element,
        anchor: 'center',
        rotationAlignment: 'map',
        pitchAlignment: 'map',
        rotation: Number(heading) || 0,
        ...options,
    }).setLngLat(lngLat);

    if (map && typeof map.getContainer === 'function') {
        marker.addTo(map);
    }
    return marker;
}

export function setMarkerHeading(marker, heading) {
    if (marker && Number.isFinite(Number(heading))) {
        marker.setRotation(Number(heading));
    }
}

export function attachSonarPing(marker) {
    const root = marker?.getElement?.();
    if (!root) return;
    root.classList?.remove?.('vessel-sonar-ping');
    if (root.querySelector?.('.vessel-sonar-ping') || typeof document === 'undefined') return;
    const ping = document.createElement('span');
    ping.className = 'vessel-sonar-ping';
    ping.setAttribute('aria-hidden', 'true');
    root.insertBefore(ping, root.firstChild || null);
}

function normalizeLngLat(target) {
    if (Array.isArray(target) && target.length >= 2) {
        return { lng: Number(target[0]), lat: Number(target[1]) };
    }
    if (target && typeof target === 'object') {
        return { lng: Number(target.lng ?? target.lon), lat: Number(target.lat) };
    }
    return { lng: NaN, lat: NaN };
}

export function smoothMoveMarker(marker, targetLngLat, heading, durationMs = 850) {
    const next = normalizeLngLat(targetLngLat);
    if (!marker || !Number.isFinite(next.lng) || !Number.isFinite(next.lat)) {
        return;
    }

    setMarkerHeading(marker, heading);

    if (typeof marker.getLngLat !== 'function' || typeof marker.setLngLat !== 'function') {
        return;
    }

    const start = marker.getLngLat();
    if (!start || (Math.abs(start.lng - next.lng) < 1e-6 && Math.abs(start.lat - next.lat) < 1e-6)) {
        marker.setLngLat([next.lng, next.lat]);
        return;
    }

    if (marker._fcMoveRaf) {
        cancelAnimationFrame(marker._fcMoveRaf);
    }

    const totalMs = Math.max(150, Number(durationMs) || 850);
    const startTs = performance.now();

    function step(now) {
        const t = Math.min(1, (now - startTs) / totalMs);
        const ease = 1 - Math.pow(1 - t, 2);
        const lng = start.lng + (next.lng - start.lng) * ease;
        const lat = start.lat + (next.lat - start.lat) * ease;
        marker.setLngLat([lng, lat]);
        if (t < 1) {
            marker._fcMoveRaf = requestAnimationFrame(step);
        } else {
            marker._fcMoveRaf = null;
        }
    }

    marker._fcMoveRaf = requestAnimationFrame(step);
}

if (typeof window !== 'undefined') {
    window.FastCargoVehicleIcons = Object.assign(window.FastCargoVehicleIcons || {}, {
        normalizeMode,
        buildVehicleSvg,
        createIcon,
        createVehicleMarker,
        setMarkerHeading,
        attachSonarPing,
        smoothMoveMarker,
    });
    delete window.FastCargoVehicleIcons.__fcShim;
}
