import { initModalController, Modal, Dropdown } from './ui/modal-controller.js';
import { initDropdownCollapse, Collapse } from './ui/dropdown-collapse.js';
import { initClipboard, copyToClipboard } from './ui/clipboard.js';

import * as FastCargoMapsCore from './maps/globe-core.js';
import * as FastCargoVehicleIcons from './maps/vehicle-markers.js';
import * as FastCargoTelemetrySocket from './maps/telemetry-socket.js';
import {
    searchPlaces,
    reverseGeocode,
    normalizeAseanResult,
    attachGeocoderInput,
} from './maps/geocoder.js';
import { initCockpitMap, initCockpitMaps } from './maps/cockpit-controller.js';
import { initLiveCorridorMap } from './maps/corridor-tracker.js';
import { initWizardRoutePlanner, updateQrisCountdown } from './maps/wizard-route-planner.js';
import { initCoordinatePicker, initCoordinatePickers } from './maps/coordinate-picker.js';
import { FastCargoFleetSimulator } from './maps/fleet-simulator.js';
import { ASEAN_CORRIDORS, initLandingGlobe } from './maps/landing-globe.js';

import * as FastCargoQris from './qris/decoder.js';
import { initAdminSettings, focusTestButton } from './settings/index.js';

const geocoderApi = {
    searchPlaces,
    reverseGeocode,
    normalizeAseanResult,
    attachGeocoderInput,
};

function exposeGlobals() {
    if (typeof window === 'undefined') {
        return;
    }

    window.bootstrap = Object.assign(window.bootstrap || {}, { Modal, Dropdown, Collapse });
    window.FastCargoClipboard = window.FastCargoClipboard || { copyToClipboard, initClipboard };
    window.FastCargoMapsCore = window.FastCargoMapsCore || FastCargoMapsCore;
    window.FastCargoVehicleIcons = Object.assign(
        window.FastCargoVehicleIcons || {},
        FastCargoVehicleIcons,
        FastCargoTelemetrySocket
    );
    delete window.FastCargoVehicleIcons.__fcShim;
    window.FastCargoTelemetrySocket = window.FastCargoTelemetrySocket || FastCargoTelemetrySocket;
    window.FastCargoGeocoder = window.FastCargoGeocoder || geocoderApi;
    window.FastCargoCockpitMaps = window.FastCargoCockpitMaps || { init: initCockpitMap, initAll: initCockpitMaps };
    window.FastCargoLiveCorridorMap = window.FastCargoLiveCorridorMap || { init: initLiveCorridorMap };
    window.FastCargoWizardMap = window.FastCargoWizardMap || { init: initWizardRoutePlanner, updateQrisCountdown };
    window.FastCargoWizardPlanner = window.FastCargoWizardPlanner || window.FastCargoWizardMap;
    window.FastCargoMapPicker = window.FastCargoMapPicker || { init: initCoordinatePicker, initAll: initCoordinatePickers };
    window.FastCargoCoordinatePicker = window.FastCargoCoordinatePicker || window.FastCargoMapPicker;
    window.FastCargoFleetSimulator = window.FastCargoFleetSimulator || FastCargoFleetSimulator;
    window.FastCargoMaritimeCruise = window.FastCargoMaritimeCruise || FastCargoFleetSimulator;
    window.FastCargoLandingGlobe = window.FastCargoLandingGlobe || { init: initLandingGlobe, ASEAN_CORRIDORS };
    window.FastCargoQris = window.FastCargoQris || FastCargoQris.default || FastCargoQris;
    window.FastCargoAdminSettings = window.FastCargoAdminSettings || {
        init: initAdminSettings,
        focusTestButton,
    };
    window.focusTestButton = focusTestButton;

    window.FastCargo = {
        ui: { Modal, Dropdown, Collapse, copyToClipboard },
        maps: {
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
        },
        qris: window.FastCargoQris,
        settings: window.FastCargoAdminSettings,
        init: initFastCargoApp,
    };
}

export function initFastCargoApp() {
    exposeGlobals();
    initModalController();
    initDropdownCollapse();
    initClipboard();
    initCockpitMaps();
    initCoordinatePickers();
    initWizardRoutePlanner();
    initLandingGlobe();
    initAdminSettings();
}

exposeGlobals();

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initFastCargoApp);
    } else {
        initFastCargoApp();
    }

    document.addEventListener('livewire:navigated', () => {
        initModalController();
        initDropdownCollapse();
        initClipboard();
        initCockpitMaps();
        initCoordinatePickers();
        initWizardRoutePlanner();
        initLandingGlobe();
        initAdminSettings();
    });
}
