(function (w) {
    'use strict';
    if (w.FastCargoTrackingMap && !w.FastCargoTrackingMap.__fcShim) return;
    w.FastCargoTrackingMap = {
        __fcShim: true,
        renderItem: function () {
            var api = w.FastCargoTrackingMap;
            return api && !api.__fcShim ? api.renderTrackingItem.apply(api, arguments) : null;
        },
        subscribeFleetTelemetry: function () {
            var api = w.FastCargoTrackingMap;
            return api && !api.__fcShim ? api.subscribeFleetTelemetry.apply(api, arguments) : null;
        },
    };
})(typeof window !== 'undefined' ? window : globalThis);
