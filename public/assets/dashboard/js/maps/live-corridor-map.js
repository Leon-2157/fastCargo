(function (w) {
    'use strict';
    if (w.FastCargoLiveCorridorMap && !w.FastCargoLiveCorridorMap.__fcShim) return;
    w.FastCargoLiveCorridorMap = {
        __fcShim: true,
        init: function (options) {
            var api = w.FastCargoLiveCorridorMap;
            if (api && !api.__fcShim && typeof api.init === 'function') {
                return api.init(options);
            }
            return null;
        },
    };
})(typeof window !== 'undefined' ? window : globalThis);
