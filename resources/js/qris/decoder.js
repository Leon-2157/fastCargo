import {
    cleanQrisString,
    calculateCrc16Ccitt,
    parseEmvcoTlv,
    resolveAcquirerLabel,
    parseEmvcoQris,
} from './emvco-parser.js';
import { decodeQrFromFile } from './image-scanner.js';

export {
    cleanQrisString,
    calculateCrc16Ccitt,
    parseEmvcoTlv,
    resolveAcquirerLabel,
    parseEmvcoQris,
    decodeQrFromFile,
};

const fastCargoQris = {
    cleanQrisString,
    calculateCrc16Ccitt,
    parseEmvcoTlv,
    parseEmvcoQris,
    resolveAcquirerLabel,
    decodeQrFromFile,
};

if (typeof window !== 'undefined') {
    window.FastCargoQris = fastCargoQris;
}

export default fastCargoQris;
