import maplibregl from 'maplibre-gl';
import { ASEAN_CAMERA } from './globe-quaternion-orbit.js';
import { toggleSatelliteBasemap } from './map-style-vector.js';
import { MAX_OPERATIONAL_ZOOM, syncZoomButtons } from './map-viewport-bounds.js';
import { t } from '../ui/i18n.js';

export function addMapControls(map, container, state, position = 'top-right') {
    const navigation = new maplibregl.NavigationControl({ showCompass: false });
    const zoomControl = {
        onAdd() {
            const group = navigation.onAdd(map);
            const zoomIn = group.querySelector('.maplibregl-ctrl-zoom-in');
            const zoomOut = group.querySelector('.maplibregl-ctrl-zoom-out');
            if (zoomIn) {
                const label = t('maps.controls.zoom_in', 'Zoom in');
                zoomIn.setAttribute('aria-label', label);
                zoomIn.setAttribute('title', label);
            }
            if (zoomOut) {
                const label = t('maps.controls.zoom_out', 'Zoom out');
                zoomOut.setAttribute('aria-label', label);
                zoomOut.setAttribute('title', label);
            }
            queueMicrotask(() => syncZoomButtons(container, map.getZoom(), state.minZoom, MAX_OPERATIONAL_ZOOM));
            return group;
        },
        onRemove() {
            navigation.onRemove();
        },
    };
    const toolbarControl = {
        onAdd() {
            const bar = document.createElement('div');
            bar.className = 'maplibregl-ctrl maplibregl-ctrl-group fc-map-toolbar';

            const layerToggle = document.createElement('button');
            layerToggle.type = 'button';
            layerToggle.className = 'fc-map-action';
            let satelliteActive = true;
            const syncLayerLabel = () => {
                layerToggle.textContent = satelliteActive
                    ? t('maps.controls.map', 'Map')
                    : t('maps.controls.satellite', 'Satellite');
                layerToggle.setAttribute('aria-pressed', String(!satelliteActive));
            };
            syncLayerLabel();
            layerToggle.disabled = true;
            map.once('load', () => { layerToggle.disabled = false; });
            layerToggle.addEventListener('click', () => {
                satelliteActive = !satelliteActive;
                toggleSatelliteBasemap(map, satelliteActive);
                syncLayerLabel();
            });

            const reset = document.createElement('button');
            reset.type = 'button';
            reset.className = 'fc-map-action';
            state.updateResetLabel = () => {
                reset.textContent = state.onReset
                    ? t('maps.controls.reset_route', 'Reset Route')
                    : t('maps.controls.reset_asean', 'Reset World');
            };
            state.updateResetLabel();
            reset.addEventListener('click', () => {
                if (typeof state.onReset === 'function') state.onReset();
                else map.flyTo(ASEAN_CAMERA);
            });

            bar.append(layerToggle, reset);
            return bar;
        },
        onRemove() {},
    };
    map.addControl(zoomControl, position);
    map.addControl(toolbarControl, position === 'top-left' ? 'top-right' : 'top-left');
}
