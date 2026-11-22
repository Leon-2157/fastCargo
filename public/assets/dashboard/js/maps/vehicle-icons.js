(function (w) {
    'use strict';
    if (w.FastCargoVehicleIcons && !w.FastCargoVehicleIcons.__fcShim) return;
    var noop = function () {};
    w.FastCargoVehicleIcons = Object.assign({
        __fcShim: true,
        normalizeMode: function (m) {
            var u = String(m || '').toUpperCase();
            return u === 'AIR' || u === 'TRUCK' || u === 'SEA' ? u : 'SEA';
        },
        createIcon: function () { return null; },
        setMarkerHeading: noop,
        smoothMoveMarker: noop,
        updateStreamBadge: noop,
        ensureCornerStatusBadge: function () { return null; },
        connectFleetSocket: function () { return noop; },
    }, w.FastCargoVehicleIcons || {});
})(typeof window !== 'undefined' ? window : globalThis);
