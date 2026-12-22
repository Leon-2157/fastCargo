import maplibregl from 'maplibre-gl';
import { createGeoJsonCircle, createGlobeMap } from './globe-core.js';

import { reverseGeocode } from './geocoder.js';
import { openCountryStatusPopup } from './country-geofence-layer.js';
import { t } from '../ui/i18n.js';

const RADIUS_SOURCE_ID = 'fc-picker-radius-src';
const RADIUS_FILL_LAYER = 'fc-picker-radius-fill';
const RADIUS_LINE_LAYER = 'fc-picker-radius-line';

export function initCoordinatePicker(container) {
    if (!container || container.dataset.fcPickerInit === '1') {
        return null;
    }
    container.dataset.fcPickerInit = '1';

    const latInput = document.getElementById(container.dataset.latInput || '');
    const lngInput = document.getElementById(container.dataset.lngInput || '');
    const radiusInput = document.getElementById(container.dataset.radiusInput || '');
    const preserveCoordinateInput = container.dataset.preserveCoordinateInput === 'true';

    const startLat = Number(latInput?.value || container.dataset.centerLat || -2.5489);
    const startLng = Number(lngInput?.value || container.dataset.centerLng || 113.9213);
    const startZoom = Number(container.dataset.centerZoom || 5);
    const getRadiusKm = () => Math.max(1, Number(radiusInput?.value || 50) || 50);

    const map = createGlobeMap(container, {
        center: [startLng, startLat],
        zoom: startZoom,
        pitch: 0,
        scrollZoom: false,
        disableSwitcher: true,
    });

    const marker = new maplibregl.Marker({
        draggable: true,
        color: '#38BDF8',
    })
        .setLngLat([startLng, startLat])
        .addTo(map);

    let currentCoords = [startLng, startLat];
    let layersReady = false;

    const updateRadiusPolygon = () => {
        if (!radiusInput || !layersReady) {
            return;
        }
        const source = map.getSource(RADIUS_SOURCE_ID);
        if (source) {
            source.setData(createGeoJsonCircle(currentCoords, getRadiusKm(), 64));
        }
    };

    if (radiusInput) {
        map.on('load', () => {
            if (!map.getSource(RADIUS_SOURCE_ID)) {
                map.addSource(RADIUS_SOURCE_ID, {
                    type: 'geojson',
                    data: createGeoJsonCircle(currentCoords, getRadiusKm(), 64),
                });
                map.addLayer({
                    id: RADIUS_FILL_LAYER,
                    type: 'fill',
                    source: RADIUS_SOURCE_ID,
                    paint: {
                        'fill-color': '#38BDF8',
                        'fill-opacity': 0.12,
                    },
                });
                map.addLayer({
                    id: RADIUS_LINE_LAYER,
                    type: 'line',
                    source: RADIUS_SOURCE_ID,
                    paint: {
                        'line-color': '#38BDF8',
                        'line-width': 1.75,
                        'line-dasharray': [3, 3],
                    },
                });
            }
            layersReady = true;
            updateRadiusPolygon();
        });
    }

    const syncInputs = (lat, lng) => {
        if (latInput) latInput.value = Number(lat).toFixed(6);
        if (lngInput) lngInput.value = Number(lng).toFixed(6);
    };

    const updatePosition = (lat, lng, shouldWriteInputs, panMap = false) => {
        if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
            return;
        }
        currentCoords = [lng, lat];
        marker.setLngLat(currentCoords);
        updateRadiusPolygon();
        if (shouldWriteInputs) {
            syncInputs(lat, lng);
        }
        if (panMap) {
            map.easeTo({ center: currentCoords, duration: 350 });
        }
    };

    let pending;
    const validatePosition = async (lat, lng, panMap = false) => {
        pending?.abort();
        pending = new AbortController();
        const { signal } = pending;
        const jurisdiction = container.dataset.jurisdictionCountry;
        let message;
        try {
            const result = await reverseGeocode(lat, lng, { signal, scope: 'world_operator_apply' });
            if (signal.aborted) return;
            if (result?.allowed && (!jurisdiction || jurisdiction === result.countryCode)) {
                updatePosition(lat, lng, !preserveCoordinateInput, panMap);
                return;
            }
            message = result?.message || t('maps.picker.choose_land', 'Choose a land location in the assigned country.');
        } catch {
            if (signal.aborted) return;
            message = t('maps.picker.lookup_unavailable', 'Address lookup unavailable.');
        }
        if (!preserveCoordinateInput) syncInputs(currentCoords[1], currentCoords[0]);
        openCountryStatusPopup(map, [lng, lat], { message });
    };

    const selectPosition = (lat, lng, panMap = false) => {
        if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;
        // Evidence forms must submit the attempted point, not the previous valid pin.
        if (preserveCoordinateInput) syncInputs(lat, lng);
        return validatePosition(lat, lng, panMap);
    };

    marker.on('dragend', () => {
        const pos = marker.getLngLat();
        marker.setLngLat(currentCoords);
        selectPosition(pos.lat, pos.lng);
    });

    map.on('click', (evt) => {
        if (evt?.lngLat) selectPosition(evt.lngLat.lat, evt.lngLat.lng);
    });

    if (latInput && lngInput) {
        const onCoordChange = () => {
            validatePosition(Number(latInput.value), Number(lngInput.value), true);
        };
        latInput.addEventListener('change', onCoordChange);
        lngInput.addEventListener('change', onCoordChange);
    }

    if (radiusInput) {
        radiusInput.addEventListener('input', updateRadiusPolygon);
    }

    const handleResize = () => map.resize();
    setTimeout(handleResize, 150);
    window.addEventListener('resize', handleResize);

    return {
        map,
        marker,
        setPosition: (lat, lng) => selectPosition(Number(lat), Number(lng), true),
        destroy: () => {
            window.removeEventListener('resize', handleResize);
            pending?.abort();
            delete container.dataset.fcPickerInit;
            map.remove();
        },
    };
}

export function initCoordinatePickers(root = document) {
    const scope = root && typeof root.querySelectorAll === 'function' ? root : document;
    const instances = [];
    scope.querySelectorAll('[data-map-picker="true"]').forEach((el) => {
        const ctrl = initCoordinatePicker(el);
        if (ctrl) instances.push(ctrl);
    });
    return instances;
}

const pickerApi = {
    initAll: initCoordinatePickers,
    init: initCoordinatePicker,
};
if (typeof window !== 'undefined') {
    window.FastCargoMapPicker = pickerApi;
    window.FastCargoCoordinatePicker = pickerApi;
}
