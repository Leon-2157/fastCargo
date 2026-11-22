(function (w) {
    'use strict';
    if (w.FastCargoMapPicker && !w.FastCargoMapPicker.__fcShim) return;
    w.FastCargoMapPicker = {
        __fcShim: true,
        initAll: function (root) {
            var api = w.FastCargoMapPicker;
            return api && !api.__fcShim && typeof api.initAll === 'function' ? api.initAll(root) : [];
        },
        init: function (container) {
            var api = w.FastCargoMapPicker;
            return api && !api.__fcShim && typeof api.init === 'function' ? api.init(container) : null;
        },
    };
    if (typeof document !== 'undefined') {
        document.addEventListener('DOMContentLoaded', function () {
            var api = w.FastCargoMapPicker;
            if (api && !api.__fcShim && typeof api.initAll === 'function') api.initAll();
        });
    }
})(typeof window !== 'undefined' ? window : globalThis);
