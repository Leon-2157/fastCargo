(function (w) {
    'use strict';
    if (w.FastCargoNetworkMap && !w.FastCargoNetworkMap.__fcShim) return;
    var noop = function () { return null; };
    w.FastCargoNetworkMap = {
        __fcShim: true,
        renderHubAnchor: function () {
            var api = w.FastCargoNetworkMap;
            return api && !api.__fcShim ? api.renderHubAnchor.apply(api, arguments) : null;
        },
        renderItem: function () {
            var api = w.FastCargoNetworkMap;
            return api && !api.__fcShim ? api.renderNetworkItem.apply(api, arguments) : noop();
        },
    };
})(typeof window !== 'undefined' ? window : globalThis);
