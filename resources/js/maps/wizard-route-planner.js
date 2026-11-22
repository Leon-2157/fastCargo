import maplibregl from 'maplibre-gl';
import { createGlobeMap, escapeHtml } from './globe-core.js';
import { attachGeocoderInput, reverseGeocode } from './geocoder.js';

const ROUTE_SRC = 'fc-wizard-route-src';
const HUB_SRC = 'fc-wizard-hub-src';
const MODE_STYLES = [
    ['fc-wizard-sea', 'SEA', '#38BDF8', null],
    ['fc-wizard-air', 'AIR', '#818CF8', [2, 3]],
    ['fc-wizard-truck', 'TRUCK', '#F59E0B', [4, 3]],
];

let activeMapState = null;
let pendingPreviewPayload = null;
let globalsBound = false;
let countdownTimer = null;

function parseOptCoord(raw) {
    if (raw === undefined || raw === null || raw === '') return null;
    const num = Number(raw);
    return Number.isFinite(num) ? num : null;
}

function buildArcCoords(fromLatLng, toLatLng, steps = 20) {
    const [lat1, lng1, lat2, lng2] = [Number(fromLatLng[0]), Number(fromLatLng[1]), Number(toLatLng[0]), Number(toLatLng[1])];
    const coords = [];
    for (let i = 0; i <= steps; i += 1) {
        const t = i / steps;
        coords.push([lng1 + (lng2 - lng1) * t, lat1 + (lat2 - lat1) * t]);
    }
    return coords;
}

export function updateQrisCountdown() {
    const wrap = document.getElementById('wizardQrisCountdownWrap');
    const countdownEl = document.getElementById('wizardQrisCountdown');
    const expiresTs = Number(wrap?.dataset?.expiresTs || 0);
    if (!wrap || !countdownEl || !Number.isFinite(expiresTs) || expiresTs <= 0) return;

    const remaining = Math.max(0, expiresTs - Math.floor(Date.now() / 1000));
    if (remaining <= 0) {
        countdownEl.textContent = 'EXPIRED';
        countdownEl.classList.add('text-danger');
        return;
    }
    countdownEl.classList.remove('text-danger');
    countdownEl.textContent = `${String(Math.floor(remaining / 60)).padStart(2, '0')}:${String(remaining % 60).padStart(2, '0')}`;
}

export function initWizardRoutePlanner(rootEl = null) {
    const root = rootEl || document.getElementById('bookingWizardGeoRoot');
    const mapCanvas = document.getElementById('wizardRoutePreviewMap');
    if (!root || !mapCanvas) return null;

    if (activeMapState && activeMapState.canvas !== mapCanvas) {
        try { activeMapState.map.remove(); } catch { /* ignore stale instance */ }
        activeMapState = null;
    }
    if (mapCanvas.dataset.fcWizardReady === '1') return activeMapState;

    root.dataset.wizardMapInitialized = '1';
    mapCanvas.dataset.fcWizardReady = '1';

    const wireIdEl = root.closest('[wire\\:id]');
    const getWire = () => (wireIdEl && window.Livewire ? window.Livewire.find(wireIdEl.getAttribute('wire:id')) : null);

    let origLat = parseOptCoord(root.dataset.originLat);
    let origLng = parseOptCoord(root.dataset.originLng);
    let destLat = parseOptCoord(root.dataset.destLat);
    let destLng = parseOptCoord(root.dataset.destLng);
    let activePinTarget = origLat !== null && origLng !== null && (destLat === null || destLng === null) ? 'dest' : 'origin';

    const setPinTarget = (target) => {
        activePinTarget = target === 'dest' ? 'dest' : 'origin';
        [['origin', 'wizardPinTargetOrigin'], ['dest', 'wizardPinTargetDest']].forEach(([key, id]) => {
            const btn = document.getElementById(id);
            if (!btn) return;
            const active = activePinTarget === key;
            btn.classList.toggle('btn-primary', active);
            btn.classList.toggle('active', active);
            btn.classList.toggle('btn-outline-primary', !active);
            btn.setAttribute('aria-pressed', String(active));
        });
    };

    [['origin', 'wizardPinTargetOrigin'], ['dest', 'wizardPinTargetDest']].forEach(([key, id]) => {
        const btn = document.getElementById(id);
        if (btn && btn.dataset.bound !== '1') {
            btn.dataset.bound = '1';
            btn.addEventListener('click', () => setPinTarget(key));
        }
    });
    setPinTarget(activePinTarget);

    const map = createGlobeMap(mapCanvas, { center: [108.0, 1.5], zoom: 3.8, pitch: 18, scrollZoom: true });
    const markers = { origin: null, dest: null };
    let layersReady = false;
    let queuedPayload = null;

    const resolvePinLabel = (inputEl, rLat, rLng) => {
        const current = inputEl ? String(inputEl.value || '').trim() : '';
        if (current !== '' && !/^Pinned Location \(/.test(current)) return current;
        const fallback = `Pinned Location (${rLat.toFixed(4)}, ${rLng.toFixed(4)})`;
        if (inputEl) inputEl.value = fallback;
        return fallback;
    };

    const tryReverseGeocodePin = (mode, rLat, rLng) => {
        const input = document.getElementById(mode === 'origin' ? 'originPinGeocodeInput' : 'destPinGeocodeInput');
        const current = input ? String(input.value || '').trim() : '';
        if (current !== '' && !/^Pinned Location \(/.test(current)) return;
        reverseGeocode(rLat, rLng).then((res) => {
            if (!res?.label) return;
            if (input) input.value = res.label;
            applyPinCoordinates(mode, rLat, rLng, res.label, res.countryCode || null);
        }).catch(() => {});
    };

    const ensureMarker = (mode, lat, lng) => {
        if (lat === null || lng === null) return;
        const lngLat = [lng, lat];
        if (markers[mode]) {
            markers[mode].setLngLat(lngLat);
            return;
        }
        const color = mode === 'origin' ? '#10B981' : '#F43F5E';
        const title = mode === 'origin' ? 'Pickup Pin' : 'Delivery Pin';
        const pinEl = document.createElement('div');
        pinEl.title = title;
        pinEl.style.cssText = `width:18px;height:18px;border-radius:9999px;background:${color};border:3px solid #F8FAFC;box-shadow:0 0 12px ${color};cursor:grab;`;

        const marker = new maplibregl.Marker({ draggable: true, element: pinEl })
            .setLngLat(lngLat)
            .setPopup(new maplibregl.Popup({ offset: 12 }).setText(title))
            .addTo(map);
        marker.on('dragend', () => {
            const pos = marker.getLngLat();
            const rLat = Number(pos.lat.toFixed(6));
            const rLng = Number(pos.lng.toFixed(6));
            const input = document.getElementById(mode === 'origin' ? 'originPinGeocodeInput' : 'destPinGeocodeInput');
            applyPinCoordinates(mode, rLat, rLng, resolvePinLabel(input, rLat, rLng), null);
            tryReverseGeocodePin(mode, rLat, rLng);
        });
        markers[mode] = marker;
    };

    function applyPinCoordinates(mode, lat, lng, label, countryCode) {
        const rLat = Number(Number(lat).toFixed(6));
        const rLng = Number(Number(lng).toFixed(6));
        if (mode === 'origin') {
            origLat = rLat;
            origLng = rLng;
        } else {
            destLat = rLat;
            destLng = rLng;
        }
        ensureMarker(mode, rLat, rLng);
        const wire = getWire();
        const method = mode === 'origin' ? 'setOriginCoordinates' : 'setDestinationCoordinates';
        if (wire && typeof wire.call === 'function') {
            wire.call(method, rLat, rLng, label || '', countryCode || null);
        }
    }

    map.on('click', (ev) => {
        if (!ev?.lngLat) return;
        const mode = activePinTarget === 'dest' ? 'dest' : 'origin';
        const rLat = Number(ev.lngLat.lat.toFixed(6));
        const rLng = Number(ev.lngLat.lng.toFixed(6));
        const inputEl = document.getElementById(mode === 'origin' ? 'originPinGeocodeInput' : 'destPinGeocodeInput');
        const hadDest = destLat !== null && destLng !== null;
        applyPinCoordinates(mode, rLat, rLng, resolvePinLabel(inputEl, rLat, rLng), null);
        tryReverseGeocodePin(mode, rLat, rLng);
        if (mode === 'origin' && !hadDest) setPinTarget('dest');
    });

    attachGeocoderInput({ inputEl: 'originPinGeocodeInput', resultsEl: 'originPinGeocodeResults', onSelect: (m) => applyPinCoordinates('origin', m.lat, m.lng, m.label, m.countryCode) });
    attachGeocoderInput({ inputEl: 'destPinGeocodeInput', resultsEl: 'destPinGeocodeResults', onSelect: (m) => applyPinCoordinates('dest', m.lat, m.lng, m.label, m.countryCode) });

    const renderRoutePreview = (payload = {}) => {
        queuedPayload = payload;
        const bounds = new maplibregl.LngLatBounds();
        let pointCount = 0;

        const nextOrig = [parseOptCoord(payload.originLat), parseOptCoord(payload.originLng)];
        const nextDest = [parseOptCoord(payload.destLat), parseOptCoord(payload.destLng)];
        if (nextOrig[0] !== null && nextOrig[1] !== null) {
            [origLat, origLng] = nextOrig;
            ensureMarker('origin', origLat, origLng);
            bounds.extend([origLng, origLat]);
            pointCount += 1;
        }
        if (nextDest[0] !== null && nextDest[1] !== null) {
            [destLat, destLng] = nextDest;
            ensureMarker('dest', destLat, destLng);
            bounds.extend([destLng, destLat]);
            pointCount += 1;
        }

        const routeFeatures = (payload.segments || []).filter((s) => Array.isArray(s?.from) && Array.isArray(s?.to)).map((seg) => {
            bounds.extend([Number(seg.from[1]), Number(seg.from[0])]).extend([Number(seg.to[1]), Number(seg.to[0])]);
            pointCount += 2;
            return { type: 'Feature', properties: { mode: String(seg.mode || 'SEA').toUpperCase() }, geometry: { type: 'LineString', coordinates: buildArcCoords(seg.from, seg.to) } };
        });

        const hubFeatures = (payload.points || []).filter((pt) => pt.kind === 'hub' && Number.isFinite(Number(pt.lat)) && Number.isFinite(Number(pt.lng))).map((pt) => {
            const lngLat = [Number(pt.lng), Number(pt.lat)];
            bounds.extend(lngLat);
            pointCount += 1;
            return { type: 'Feature', properties: { color: pt.color || '#38BDF8', label: pt.label || 'Transit Hub' }, geometry: { type: 'Point', coordinates: lngLat } };
        });

        if (layersReady) {
            map.getSource(ROUTE_SRC)?.setData({ type: 'FeatureCollection', features: routeFeatures });
            map.getSource(HUB_SRC)?.setData({ type: 'FeatureCollection', features: hubFeatures });
        }

        if (pointCount >= 2 && !bounds.isEmpty()) map.fitBounds(bounds, { padding: 36, maxZoom: 9, duration: 500 });
        else if (pointCount === 1 && !bounds.isEmpty()) map.flyTo({ center: bounds.getCenter(), zoom: 10.5, pitch: 24 });
        else map.jumpTo({ center: [108.0, 1.5], zoom: 3.8, pitch: 18 });
        setTimeout(() => map.resize(), 150);
    };

    map.on('load', () => {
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
            if (feat) new maplibregl.Popup({ offset: 10 }).setLngLat(feat.geometry.coordinates).setHTML(`<strong>${escapeHtml(feat.properties?.label || 'Transit Hub')}</strong>`).addTo(map);
        });
        layersReady = true;
        if (queuedPayload) renderRoutePreview(queuedPayload);
    });

    activeMapState = { map, canvas: mapCanvas, renderRoutePreview };
    try {
        const initialPreview = pendingPreviewPayload || JSON.parse(root.dataset.initialPreview || '{}');
        pendingPreviewPayload = null;
        renderRoutePreview(initialPreview);
    } catch { /* ignore malformed preview JSON */ }
    return activeMapState;
}

function syncWizardUi() {
    initWizardRoutePlanner(document.getElementById('bookingWizardGeoRoot'));
    updateQrisCountdown();
}

function registerLivewireCommitHook() {
    if (window.Livewire && typeof window.Livewire.hook === 'function' && !window.__fcWizardHooked) {
        window.__fcWizardHooked = true;
        window.Livewire.hook('commit', ({ succeed }) => succeed(() => requestAnimationFrame(syncWizardUi)));
    }
}

if (typeof window !== 'undefined' && !globalsBound) {
    globalsBound = true;
    window.addEventListener('wizard-route-preview-updated', (ev) => {
        const detail = ev.detail || {};
        const payload = Array.isArray(detail) ? detail[0] || {} : detail;
        if (activeMapState && document.body.contains(activeMapState.canvas)) activeMapState.renderRoutePreview(payload);
        else pendingPreviewPayload = payload;
    });
    window.addEventListener('wizard-step-changed', () => setTimeout(syncWizardUi, 50));
    document.addEventListener('click', (ev) => {
        const btn = ev.target.closest('[data-wizard-copy]');
        const value = btn?.getAttribute('data-copy-value');
        if (!value || !navigator.clipboard || !window.isSecureContext) return;
        const orig = btn.innerHTML;
        navigator.clipboard.writeText(value).then(() => {
            btn.innerHTML = '<i class="fas fa-check text-success" aria-hidden="true"></i>';
            setTimeout(() => { btn.innerHTML = orig; }, 1600);
        }).catch(() => {});
    });
    document.addEventListener('DOMContentLoaded', () => {
        syncWizardUi();
        if (!countdownTimer) countdownTimer = setInterval(updateQrisCountdown, 1000);
    });
    document.addEventListener('livewire:navigated', syncWizardUi);
    document.addEventListener('livewire:init', registerLivewireCommitHook);
    registerLivewireCommitHook();
}

window.FastCargoWizardMap = { init: initWizardRoutePlanner };
