(function (w) {
    'use strict';
    if (w.FastCargoWizardMap && !w.FastCargoWizardMap.__fcShim) return;
    w.FastCargoWizardMap = {
        __fcShim: true,
        init: function (root) {
            var api = w.FastCargoWizardMap;
            return api && !api.__fcShim && typeof api.init === 'function' ? api.init(root) : null;
        },
    };
    if (typeof document !== 'undefined') {
        document.addEventListener('DOMContentLoaded', function () {
            var api = w.FastCargoWizardMap;
            if (api && !api.__fcShim && typeof api.init === 'function') api.init();
        });
    }
})(typeof window !== 'undefined' ? window : globalThis);
