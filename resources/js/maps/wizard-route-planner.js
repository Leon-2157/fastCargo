import maplibregl from 'maplibre-gl';
import { createGlobeMap } from './globe-core.js';
import { openCountryStatusPopup, queryBlockedCountryFeature } from './country-geofence-layer.js';
import { attachGeocoderInput, reverseGeocode } from './geocoder.js';
import { drawWizardPreview, mountWizardLayers } from './wizard-map-scene.js';
import { t } from '../ui/i18n.js';

let activeMapState = null;
let pendingPreviewPayload = null;
let globalsBound = false;

function parseOptCoord(raw) {
    if (raw === undefined || raw === null || raw === '') return null;
    const num = Number(raw);
    return Number.isFinite(num) ? num : null;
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
            btn.classList.toggle('active', active);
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

    const map = createGlobeMap(mapCanvas, { center: [108.0, 1.5], zoom: 3.8, pitch: 0, scrollZoom: true });
    const markers = { origin: null, dest: null };
    let layersReady = false;
    let queuedPayload = null;

    const pending = { origin: null, dest: null };
    const inputFor = (mode) => document.getElementById(mode + 'PinGeocodeInput');
    const previousPoint = (mode) => mode === 'origin' ? [origLat, origLng] : [destLat, destLng];

    async function validatePin(mode, lat, lng, match = null) {
        pending[mode]?.abort();
        const controller = new AbortController();
        pending[mode] = controller;
        const { signal } = controller;
        try {
            const result = match || await reverseGeocode(lat, lng, { signal });
            if (signal.aborted || !mapCanvas.isConnected) return;
            if (result?.allowed === false) {
                openCountryStatusPopup(map, [lng, lat], { name: result.country_name, state: result.reason, message: result.message });
                return;
            }
            const method = mode === 'origin' ? 'setOriginCoordinates' : 'setDestinationCoordinates';
            const wire = getWire();
            const accepted = result ? await wire?.call(method, lat, lng, result.label, result.countryCode) : false;
            if (signal.aborted) return;
            if (!result || accepted !== true) {
                openCountryStatusPopup(map, [lng, lat], {
                    name: result?.countryName || result?.title || t('maps.geofence.shipping_location', 'Shipping location'),
                    state: 'SUSPENDED',
                    message: t('maps.wizard.pin_rejected', 'No active FastCargo hub covers this location. Please choose another address or pin.'),
                });
                return;
            }
            if (inputFor(mode)) inputFor(mode).value = result.label;
            ensureMarker(mode, lat, lng);
            if (mode === 'origin' && destLat === null) setPinTarget('dest');
        } catch (error) {
            if (!signal.aborted) {
                openCountryStatusPopup(map, [lng, lat], {
                    state: 'SUSPENDED',
                    message: error?.message || t('maps.wizard.lookup_unavailable', 'Address lookup is unavailable. Try again.'),
                });
            }
        } finally {
            if (!signal.aborted && markers[mode] && previousPoint(mode)[0] !== null) {
                const [savedLat, savedLng] = previousPoint(mode);
                markers[mode].setLngLat([savedLng, savedLat]);
            }
        }
    }

    const ensureMarker = (mode, lat, lng) => {
        if (lat === null || lng === null) return;
        const lngLat = [lng, lat];
        if (markers[mode]) {
            markers[mode].setLngLat(lngLat);
            return;
        }
        const color = mode === 'origin' ? '#10B981' : '#F43F5E';
        const title = mode === 'origin'
            ? t('maps.wizard.pickup_pin', 'Pickup Pin')
            : t('maps.wizard.delivery_pin', 'Delivery Pin');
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
            const [savedLat, savedLng] = previousPoint(mode);
            marker.setLngLat([savedLng, savedLat]);
            validatePin(mode, rLat, rLng);
        });
        markers[mode] = marker;
    };

    map.on('click', (event) => {
        if (!event.lngLat || (map.getLayer('fc-wizard-hubs') && map.queryRenderedFeatures(event.point, { layers: ['fc-wizard-hubs'] }).length)) return;
        if (queryBlockedCountryFeature(map, event.point)) return;
        validatePin(activePinTarget, Number(event.lngLat.lat.toFixed(6)), Number(event.lngLat.lng.toFixed(6)));
    });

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
        } else {
            origLat = origLng = null;
            markers.origin?.remove();
            markers.origin = null;
        }
        if (nextDest[0] !== null && nextDest[1] !== null) {
            [destLat, destLng] = nextDest;
            ensureMarker('dest', destLat, destLng);
            bounds.extend([destLng, destLat]);
            pointCount += 1;
        } else {
            destLat = destLng = null;
            markers.dest?.remove();
            markers.dest = null;
        }

        drawWizardPreview(map, payload, bounds, pointCount, layersReady);
    };

    const clearAddress = (target, clearInput = false) => {
        pending[target]?.abort();
        const isOrigin = target === 'origin';
        if (clearInput && inputFor(target)) {
            inputFor(target).value = '';
        }
        if ((isOrigin ? origLat : destLat) === null && !clearInput) return;

        renderRoutePreview({
            originLat: isOrigin ? null : origLat,
            originLng: isOrigin ? null : origLng,
            destLat: isOrigin ? destLat : null,
            destLng: isOrigin ? destLng : null,
        });
        getWire()?.call('clearRouteAddress', target);
    };

    for (const target of ['origin', 'dest']) {
        attachGeocoderInput({
            inputEl: `${target}PinGeocodeInput`,
            resultsEl: `${target}PinGeocodeResults`,
            onInput: (val) => {
                if (typeof val === 'string' && val.trim() === '') {
                    clearAddress(target);
                }
            },
            onSelect: (match) => validatePin(target, match.lat, match.lng, match),
        });

        const clearBtn = document.getElementById(`${target}PinClearBtn`);
        if (clearBtn && clearBtn.dataset.bound !== '1') {
            clearBtn.dataset.bound = '1';
            clearBtn.addEventListener('click', () => clearAddress(target, true));
        }
    }

    map.on('load', () => {
        mountWizardLayers(map);
        layersReady = true;
        if (queuedPayload) renderRoutePreview(queuedPayload);
    });

    map.once('remove', () => Object.values(pending).forEach((request) => request?.abort()));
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
    window.addEventListener('wizard-addresses-synced', (ev) => {
        const detail = ev.detail || {};
        const payload = Array.isArray(detail) ? detail[0] || {} : detail;
        const originInput = document.getElementById('originPinGeocodeInput');
        const destInput = document.getElementById('destPinGeocodeInput');
        if (originInput && typeof payload.originAddress === 'string') originInput.value = payload.originAddress;
        if (destInput && typeof payload.destinationAddress === 'string') destInput.value = payload.destinationAddress;
    });
    window.addEventListener('wizard-step-changed', () => setTimeout(syncWizardUi, 50));
    document.addEventListener('DOMContentLoaded', () => {
        syncWizardUi();
    });
    document.addEventListener('livewire:navigated', syncWizardUi);
    document.addEventListener('livewire:init', registerLivewireCommitHook);
    registerLivewireCommitHook();
}

const wizardApi = { init: initWizardRoutePlanner };
if (typeof window !== 'undefined') {
    window.FastCargoWizardMap = wizardApi;
    window.FastCargoWizardPlanner = wizardApi;
}
