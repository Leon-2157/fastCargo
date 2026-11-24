import * as FastCargoMapsCore from './globe-core.js';
import * as FastCargoVehicleIcons from './vehicle-markers.js';
import { bindVehiclePopup } from './vehicle-popup.js';
import * as FastCargoTelemetrySocket from './telemetry-socket.js';
import {
    searchPlaces,
    reverseGeocode,
    normalizeAseanResult,
    attachGeocoderInput,
} from './geocoder.js';
import { initCockpitMap, initCockpitMaps } from './cockpit-controller.js';
import { initLiveCorridorMap } from './corridor-tracker.js';
import { initWizardRoutePlanner } from './wizard-route-planner.js';
import { initCoordinatePicker, initCoordinatePickers } from './coordinate-picker.js';
import { FastCargoFleetSimulator } from './fleet-simulator.js';
import { initLandingGlobe, ASEAN_CORRIDORS } from './landing-globe.js';
import * as FastCargoRouteAnimator from './route-animator.js';
import { initOperatorFleetMap } from './fleet-telemetry-map.js';

const geocoderApi = {
    searchPlaces,
    reverseGeocode,
    normalizeAseanResult,
    attachGeocoderInput,
};

let initialized = false;

export function exposeMapGlobals() {
    if (typeof window === 'undefined') {
        return;
    }

    const prevQueues = window.__fcLazyMapCalls || {};

    const prevCockpit = window.FastCargoCockpitMaps && !window.FastCargoCockpitMaps.__fcLazyQueue
        ? window.FastCargoCockpitMaps
        : {};

    window.FastCargoMapsCore = FastCargoMapsCore;
    window.FastCargoVehicleIcons = Object.assign({}, FastCargoVehicleIcons, FastCargoTelemetrySocket, { bindVehiclePopup });
    delete window.FastCargoVehicleIcons.__fcShim;
    window.FastCargoTelemetrySocket = FastCargoTelemetrySocket;
    window.FastCargoGeocoder = geocoderApi;
    window.FastCargoCockpitMaps = Object.assign(prevCockpit, { init: initCockpitMap, initAll: initCockpitMaps });
    delete window.FastCargoCockpitMaps.__fcLazyQueue;
    window.FastCargoLiveCorridorMap = { init: initLiveCorridorMap };
    window.FastCargoWizardMap = { init: initWizardRoutePlanner };
    window.FastCargoWizardPlanner = window.FastCargoWizardMap;
    window.FastCargoMapPicker = { init: initCoordinatePicker, initAll: initCoordinatePickers };
    window.FastCargoCoordinatePicker = window.FastCargoMapPicker;
    window.FastCargoFleetSimulator = FastCargoFleetSimulator;
    window.FastCargoMaritimeCruise = FastCargoFleetSimulator;
    window.FastCargoLandingGlobe = { init: initLandingGlobe, ASEAN_CORRIDORS };
    window.FastCargoRouteAnimator = FastCargoRouteAnimator;
    window.FastCargoFleetTelemetryMap = { init: initOperatorFleetMap };

    if (window.FastCargo) {
        window.FastCargo.maps = {
            core: window.FastCargoMapsCore,
            vehicles: window.FastCargoVehicleIcons,
            socket: window.FastCargoTelemetrySocket,
            geocoder: window.FastCargoGeocoder,
            initCockpitMaps,
            initLiveCorridorMap,
            initWizardRoutePlanner,
            initCoordinatePickers,
            FastCargoFleetSimulator,
            initLandingGlobe,
            routeAnimator: window.FastCargoRouteAnimator,
        };
    }

    const flush = (key, target, method) => {
        const list = prevQueues[key];
        if (!Array.isArray(list)) return;
        prevQueues[key] = [];
        list.forEach((args) => target?.[method]?.(...args));
    };

    flush('corridorInit', window.FastCargoLiveCorridorMap, 'init');
    flush('cockpitInit', window.FastCargoCockpitMaps, 'init');
    flush('cockpitInitAll', window.FastCargoCockpitMaps, 'initAll');
    flush('wizardInit', window.FastCargoWizardMap, 'init');
    flush('pickerInit', window.FastCargoMapPicker, 'init');
    flush('pickerInitAll', window.FastCargoMapPicker, 'initAll');
}

export function initMapsEntry() {
    exposeMapGlobals();
    initCockpitMaps();
    initCoordinatePickers();
    initWizardRoutePlanner();

    if (!initialized && typeof window !== 'undefined') {
        initialized = true;
        window.__fcMapsReady = true;
        const readyCbs = Array.isArray(window.__fcMapsReadyQueue) ? window.__fcMapsReadyQueue.splice(0) : [];
        readyCbs.forEach((cb) => {
            try {
                cb(window.FastCargo?.maps);
            } catch {
                // Keep subsequent callbacks running if one page script throws
            }
        });
        if (typeof document !== 'undefined') {
            document.dispatchEvent(new CustomEvent('fastcargo:maps-ready'));
        }
    }
}

initMapsEntry();

export {
    FastCargoMapsCore,
    FastCargoVehicleIcons,
    FastCargoTelemetrySocket,
    geocoderApi,
    initCockpitMap,
    initCockpitMaps,
    initLiveCorridorMap,
    initWizardRoutePlanner,
    initCoordinatePicker,
    initCoordinatePickers,
    FastCargoFleetSimulator,
    ASEAN_CORRIDORS,
    initLandingGlobe,
};
