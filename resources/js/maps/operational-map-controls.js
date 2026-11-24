import maplibregl from 'maplibre-gl';
import { ASEAN_CAMERA } from './globe-quaternion-orbit.js';
import { toggleSatelliteBasemap } from './map-style-vector.js';
import { MAX_OPERATIONAL_ZOOM, syncZoomButtons } from './map-viewport-bounds.js';

export function addMapControls(map, container, state, position = 'top-right') {
    const navigation = new maplibregl.NavigationControl({ showCompass: false });
    const isId = document.documentElement.lang.startsWith('id');
    const controls = {
        onAdd() {
            const group = navigation.onAdd(map);
            const satellite = document.createElement('button');
            satellite.type = 'button';
            satellite.className = 'fc-map-reset min-h-[44px]';
            satellite.textContent = isId ? 'Satelit' : 'Satellite';
            satellite.setAttribute('aria-pressed', 'false');
            satellite.disabled = true;
            map.once('load', () => { satellite.disabled = false; });
            satellite.addEventListener('click', () => {
                const enabled = satellite.getAttribute('aria-pressed') !== 'true';
                toggleSatelliteBasemap(map, enabled);
                satellite.setAttribute('aria-pressed', String(enabled));
            });
            const reset = document.createElement('button');
            reset.type = 'button';
            reset.className = 'fc-map-reset';
            state.updateResetLabel = () => {
                reset.textContent = state.onReset ? (isId ? 'Reset Rute' : 'Reset Route') : (isId ? 'Reset Tampilan ASEAN' : 'Reset ASEAN View');
            };
            state.updateResetLabel();
            reset.addEventListener('click', () => {
                if (typeof state.onReset === 'function') state.onReset();
                else map.flyTo(ASEAN_CAMERA);
            });
            group.append(satellite, reset);
            queueMicrotask(() => syncZoomButtons(container, map.getZoom(), state.minZoom, MAX_OPERATIONAL_ZOOM));
            return group;
        },
        onRemove() {
            navigation.onRemove();
        },
    };
    map.addControl(controls, position);
}
