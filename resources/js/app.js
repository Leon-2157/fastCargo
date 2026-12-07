import { t, currentLocale, translateStatus } from './ui/i18n.js';
import { initCustomerCockpit } from './dashboard/customer-cockpit.js';
import { initGlobalStarfield } from './ui/global-starfield.js';
import { initModalController, Modal, Dropdown } from './ui/modal-controller.js';
import { initDropdownCollapse, Collapse } from './ui/dropdown-collapse.js';
import { initClipboard, copyToClipboard } from './ui/clipboard.js';
import { initResponsiveTables } from './ui/responsive-tables.js';
import { initNotificationCenter } from './ui/notifications.js';
import { initOnboardingTour } from './ui/onboarding-tour.js';
import { initGovernanceContent } from './ui/governance-content.js';
import { initOperatorQrScanner } from './operator/qr-scanner.js';
import { initBulkLegActions } from './operator/bulk-leg-actions.js';
import { initLiveGpsPush } from './operator/live-gps-push.js';
import { initEpodTerminal } from './operator/epod-terminal.js';
import { initOperatorDashboardTabs } from './operator/dashboard-tabs.js';
import { syncWizardQrisCountdown } from './qris/wizard-countdown.js';
import * as FastCargoQris from './qris/decoder.js';

const MAP_SELECTOR = [
    '#shipmentMap',
    '#adminShipmentMap',
    '#trackingMap',
    '#fleetMap',
    '#operatorBookingMap',
    '#countryBookingMap',
    '#bookingWizardGeoRoot',
    '#wizardRoutePreviewMap',
    '[id$="CockpitMap"]',
    '[id$="CoordinateMap"]',
    '[data-cockpit-map-root]',
    '[data-corridor-map-root]',
    '[data-map-picker]',
    '[data-map-module]',
].join(', ');

let mapsPromise = null;
let landingPromise = null;
let settingsPromise = null;

function loadAdminSettings() {
    if (!window.FastCargoAdminSettingsConfig) return;
    settingsPromise ??= import('./settings/index.js').catch((error) => {
        settingsPromise = null;
        throw error;
    });
    settingsPromise.then((settings) => settings.initAdminSettings()).catch(console.error);
}

function installLazyMapProxies() {
    if (typeof window === 'undefined' || window.__fcMapsReady) {
        return;
    }

    const queues = (window.__fcLazyMapCalls = window.__fcLazyMapCalls || {});
    const queueCall = (key, args) => {
        queues[key] = queues[key] || [];
        queues[key].push(args);
        loadMapsModule();
    };

    if (!window.FastCargoLiveCorridorMap || window.FastCargoLiveCorridorMap.__fcShim) {
        window.FastCargoLiveCorridorMap = {
            __fcLazyQueue: true,
            init: (...args) => queueCall('corridorInit', args),
        };
    }
    if (!window.FastCargoCockpitMaps || window.FastCargoCockpitMaps.__fcShim) {
        window.FastCargoCockpitMaps = {
            __fcLazyQueue: true,
            init: (...args) => queueCall('cockpitInit', args),
            initAll: (...args) => queueCall('cockpitInitAll', args),
        };
    }
    if (!window.FastCargoWizardMap || window.FastCargoWizardMap.__fcShim) {
        const stub = {
            __fcLazyQueue: true,
            init: (...args) => queueCall('wizardInit', args),
        };
        window.FastCargoWizardMap = stub;
        window.FastCargoWizardPlanner = stub;
    }
    if (!window.FastCargoMapPicker || window.FastCargoMapPicker.__fcShim) {
        const stub = {
            __fcLazyQueue: true,
            init: (...args) => queueCall('pickerInit', args),
            initAll: (...args) => queueCall('pickerInitAll', args),
        };
        window.FastCargoMapPicker = stub;
        window.FastCargoCoordinatePicker = stub;
    }
}

export function onMapsReady(callback) {
    if (typeof callback !== 'function' || typeof window === 'undefined') {
        return;
    }
    if (window.__fcMapsReady) {
        callback(window.FastCargo?.maps);
        return;
    }
    window.__fcMapsReadyQueue = window.__fcMapsReadyQueue || [];
    window.__fcMapsReadyQueue.push(callback);
    loadMapsModule();
}

export function loadMapsModule() {
    if (!mapsPromise) {
        mapsPromise = import('./maps/maps-entry.js');
    } else {
        mapsPromise.then((mod) => mod.initMapsEntry());
    }
    return mapsPromise;
}

function detectAndBootMaps() {
    if (typeof document === 'undefined') {
        return;
    }

    if (document.querySelector('#landingGlobeMap, [data-landing-globe]')) {
        if (!landingPromise) {
            landingPromise = import('./maps/landing-globe.js').then((mod) => {
                mod.initLandingGlobe();
                return mod;
            });
        } else {
            landingPromise.then((mod) => mod.initLandingGlobe());
        }
    }

    if (document.querySelector(MAP_SELECTOR)) {
        loadMapsModule();
    }
}

function exposeGlobals() {
    if (typeof window === 'undefined') {
        return;
    }

    window.bootstrap = Object.assign(window.bootstrap || {}, { Modal, Dropdown, Collapse });
    window.FastCargoClipboard = window.FastCargoClipboard || { copyToClipboard, initClipboard };
    window.FastCargoQris = window.FastCargoQris || FastCargoQris.default || FastCargoQris;
    window.FastCargoAdminSettings = window.FastCargoAdminSettings || {
        init: loadAdminSettings,
        focusTestButton: () => settingsPromise?.then((settings) => settings.focusTestButton()),
    };
    window.focusTestButton ??= window.FastCargoAdminSettings.focusTestButton;

    installLazyMapProxies();

    window.FastCargo = Object.assign(window.FastCargo || {}, {
        i18n: { t, currentLocale, translateStatus },
        ui: { Modal, Dropdown, Collapse, copyToClipboard },
        qris: window.FastCargoQris,
        settings: window.FastCargoAdminSettings,
        onMapsReady,
        loadMapsModule,
        init: initFastCargoApp,
    });
}

export function initFastCargoApp() {
    if (document.querySelector('#systemHealth')) {
        import('./admin/system-health.js').catch(console.error);
    }

    exposeGlobals();
    initGlobalStarfield();
    initModalController();
    initDropdownCollapse();
    initClipboard();
    initResponsiveTables();
    initNotificationCenter();
    initCustomerCockpit();
    initOnboardingTour();
    initGovernanceContent();
    initOperatorQrScanner();
    initBulkLegActions();
    initLiveGpsPush();
    initEpodTerminal();
    initOperatorDashboardTabs();
    loadAdminSettings();
    detectAndBootMaps();
    syncWizardQrisCountdown();
    syncBookingWizard();
    registerServiceWorker();
}

function syncBookingWizard(focusError = false) {
    const root = document.getElementById('bookingWizardRoot');
    if (!root) return;

    for (const error of root.querySelectorAll('[data-wizard-field-error]')) {
        const input = document.getElementById(error.dataset.wizardFieldError);
        input?.setAttribute('aria-invalid', String(!error.hidden));
    }

    if (focusError) {
        root.querySelector('input[aria-invalid="true"], select[aria-invalid="true"], textarea[aria-invalid="true"], [role="radiogroup"][aria-invalid="true"] input:not(:disabled)')?.focus();
    }

    const success = root.querySelector('#wizardSuccessModal');
    if (success) {
        if (success.dataset.fcCancelBound !== '1') {
            success.dataset.fcCancelBound = '1';
            success.addEventListener('cancel', (event) => {
                event.preventDefault();
                success.querySelector('[data-wizard-dismiss]')?.click();
            });
        }
        if (!success.open) {
            success.showModal();
        }
    }
}

function registerServiceWorker() {
    if (typeof window === 'undefined' || !('serviceWorker' in navigator) || window.__fcSwRegistered) {
        return;
    }
    if (!window.isSecureContext) {
        return;
    }
    window.__fcSwRegistered = true;
    navigator.serviceWorker.register('/sw.js').catch(() => { window.__fcSwRegistered = false; });
}

exposeGlobals();

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initFastCargoApp);
    } else {
        initFastCargoApp();
    }

    document.addEventListener('livewire:navigated', () => {
        initCustomerCockpit();
        initGlobalStarfield();
        initModalController();
        initDropdownCollapse();
        initClipboard();
        initResponsiveTables();
        initOperatorQrScanner();
        initEpodTerminal();
        initOperatorDashboardTabs();
        loadAdminSettings();
        detectAndBootMaps();
        syncWizardQrisCountdown();
        syncBookingWizard();
    });

    document.addEventListener('livewire:init', () => {
        if (window.Livewire && typeof window.Livewire.hook === 'function' && !window.__fcAppCommitHooked) {
            window.__fcAppCommitHooked = true;
            window.Livewire.hook('morph.removing', ({ el }) => {
                if (el.matches('dialog#wizardSuccessModal[open]')) el.close();
            });
            window.Livewire.hook('commit', ({ component, commit, succeed }) => {
                succeed(() => requestAnimationFrame(() => {
                    detectAndBootMaps();
                    syncWizardQrisCountdown();
                    if (component.el?.id === 'bookingWizardRoot') {
                        syncBookingWizard(commit.calls.some(({ method }) => ['nextStep', 'openCustomsReview'].includes(method)));
                    }
                }));
            });
        }
    });
}
