(function (global) {
    'use strict';

    var api = global.FastCargoQris || (global.FastCargo && global.FastCargo.qris);
    if (api) {
        global.FastCargoQris = api;
        return;
    }

    var missing = function () {
        throw new Error('FastCargoQris Vite module is not loaded.');
    };
    global.FastCargoQris = {
        cleanQrisString: function (raw) { return String(raw || '').trim(); },
        calculateCrc16Ccitt: missing,
        parseEmvcoTlv: missing,
        parseEmvcoQris: missing,
        resolveAcquirerLabel: missing,
        decodeQrFromFile: function () {
            return Promise.reject(new Error('FastCargoQris Vite module is not loaded.'));
        },
    };
}(typeof window !== 'undefined' ? window : globalThis));
