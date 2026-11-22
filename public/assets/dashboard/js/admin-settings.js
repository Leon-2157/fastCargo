(function (global) {
    'use strict';

    if (typeof global.focusTestButton !== 'function') {
        global.focusTestButton = function () {
            if (global.FastCargoAdminSettings && typeof global.FastCargoAdminSettings.focusTestButton === 'function') {
                global.FastCargoAdminSettings.focusTestButton();
            }
        };
    }

    if (global.FastCargoAdminSettings && typeof global.FastCargoAdminSettings.init === 'function') {
        global.FastCargoAdminSettings.init();
    }
}(typeof window !== 'undefined' ? window : globalThis));
