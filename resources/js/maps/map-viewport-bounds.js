export const MAX_OPERATIONAL_ZOOM = 17.5;
export const FLAT_NORTH_LAT = 78;
export const FLAT_SOUTH_LAT = -60;

const WORLD_TILE_PX = 512;
const GLOBE_MIN_FLOOR = 1.8;
const GLOBE_MIN_CEIL = 2.25;

export function latToMercatorY(lat) {
    const clamped = Math.max(-85.051129, Math.min(85.051129, Number(lat) || 0));
    const rad = (clamped * Math.PI) / 180;
    return 0.5 - Math.log(Math.tan(Math.PI / 4 + rad / 2)) / (2 * Math.PI);
}

export function mercatorYToLat(y) {
    const clamped = Math.max(0, Math.min(1, Number.isFinite(y) ? y : 0.5));
    return (360 / Math.PI) * Math.atan(Math.exp(Math.PI * (1 - 2 * clamped))) - 90;
}

const Y_TOP = latToMercatorY(FLAT_NORTH_LAT);
const Y_BOTTOM = latToMercatorY(FLAT_SOUTH_LAT);
const USABLE_Y_SPAN = Y_BOTTOM - Y_TOP;

export function computeFlatMinZoom(width, height) {
    const w = Math.max(120, Number(width) || 640);
    const h = Math.max(120, Number(height) || 480);
    const zoomX = Math.log2(w / WORLD_TILE_PX);
    const zoomY = Math.log2(h / (WORLD_TILE_PX * USABLE_Y_SPAN));
    return Math.min(MAX_OPERATIONAL_ZOOM, Math.max(zoomX, zoomY) + 0.01);
}

export function computeGlobeMinZoom(width, height) {
    const w = Math.max(240, Number(width) || 640);
    const h = Math.max(240, Number(height) || 480);
    const minDim = Math.min(w, h);
    const ideal = Math.log2((0.82 * minDim) / 102);
    return Math.max(GLOBE_MIN_FLOOR, Math.min(GLOBE_MIN_CEIL, ideal));
}

export function constrainCamera({ center, zoom, flat, width, height }) {
    const minZoom = flat ? computeFlatMinZoom(width, height) : computeGlobeMinZoom(width, height);
    const rawZoom = Number.isFinite(Number(zoom)) ? Number(zoom) : minZoom;
    const clampedZoom = Math.max(minZoom, Math.min(MAX_OPERATIONAL_ZOOM, rawZoom));
    const rawLng = Number(center?.lng ?? (Array.isArray(center) ? center[0] : 0)) || 0;
    const rawLat = Number(center?.lat ?? (Array.isArray(center) ? center[1] : 0)) || 0;

    if (!flat) {
        const wrappedLng = ((((rawLng + 180) % 360) + 360) % 360) - 180;
        const clampedLat = Math.max(-89.999, Math.min(89.999, rawLat));
        return { center: [wrappedLng, clampedLat], zoom: clampedZoom, minZoom, maxZoom: MAX_OPERATIONAL_ZOOM };
    }

    const w = Math.max(120, Number(width) || 640);
    const h = Math.max(120, Number(height) || 480);
    const worldPx = WORLD_TILE_PX * (2 ** clampedZoom);
    const halfX = Math.min(0.5, w / (2 * worldPx));
    const halfY = Math.min(USABLE_Y_SPAN / 2, h / (2 * worldPx));

    // Clamp longitude before normalizing so dragging against +-180 stops instead of wrapping across the Pacific.
    const nonWrappingLng = Math.max(-180, Math.min(180, rawLng));
    const xCenter = Math.max(halfX, Math.min(1 - halfX, (nonWrappingLng + 180) / 360));
    const yCenter = Math.max(Y_TOP + halfY, Math.min(Y_BOTTOM - halfY, latToMercatorY(rawLat)));

    return {
        center: [xCenter * 360 - 180, mercatorYToLat(yCenter)],
        zoom: clampedZoom,
        minZoom,
        maxZoom: MAX_OPERATIONAL_ZOOM,
    };
}

export function syncZoomButtons(container, zoom, minZoom, maxZoom = MAX_OPERATIONAL_ZOOM) {
    if (!container || typeof container.querySelector !== 'function') return;
    const z = Number(zoom);
    if (!Number.isFinite(z)) return;
    const atMax = z >= maxZoom - 0.02;
    const atMin = z <= minZoom + 0.02;

    const zoomIn = container.querySelector('.maplibregl-ctrl-zoom-in');
    const zoomOut = container.querySelector('.maplibregl-ctrl-zoom-out');
    if (zoomIn) {
        zoomIn.disabled = atMax;
        zoomIn.setAttribute('aria-disabled', String(atMax));
    }
    if (zoomOut) {
        zoomOut.disabled = atMin;
        zoomOut.setAttribute('aria-disabled', String(atMin));
    }
}

