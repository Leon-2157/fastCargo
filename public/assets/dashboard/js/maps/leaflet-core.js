(function (w) {
    'use strict';
    if (w.FastCargoMapsCore && !w.FastCargoMapsCore.__fcShim) return;
    w.FastCargoMapsCore = Object.assign({
        __fcShim: true,
        MARKER_STYLES: {},
        escapeHtml: function (v) { return String(v == null ? '' : v); },
        sanitizeInternalUrl: function (u) { return typeof u === 'string' && /^\/(?![/\\])[^\x00-\x1f\x7f]*$/.test(u) ? u : null; },
        attachTileLayer: function (map, notice, opts) {
            var core = w.FastCargoMapsCore;
            return core && !core.__fcShim && core.attachLayerSwitcher ? core.attachLayerSwitcher(map, notice, opts) : null;
        },
        buildLegendItems: function () { return ''; },
        buildStandardPopup: function () { return ''; },
    }, w.FastCargoMapsCore || {});
})(typeof window !== 'undefined' ? window : globalThis);
