import { t } from '../ui/i18n.js';

const textEncoder = typeof TextEncoder !== 'undefined' ? new TextEncoder() : null;
const textDecoder = typeof TextDecoder !== 'undefined' ? new TextDecoder('utf-8') : null;

const ACQUIRER_MAP = [
    ['GO-JEK', 'GoPay / GoBiz'],
    ['GOPAY', 'GoPay / GoBiz'],
    ['SHOPEE', 'ShopeePay'],
    ['AIRPAY', 'ShopeePay'],
    ['DANA', 'DANA'],
    ['LINKAJA', 'LinkAja'],
    ['OVO', 'OVO'],
    ['BCA', 'BCA QRIS'],
    ['BRI', 'BRI QRIS'],
    ['MANDIRI', 'Bank Mandiri'],
    ['BNI', 'BNI QRIS'],
    ['NOBU', 'Nobu Bank QRIS'],
    ['QRIS.WWW', 'QRIS National'],
];

function encodeUtf8(str) {
    if (textEncoder) {
        return textEncoder.encode(str);
    }
    const utf8 = unescape(encodeURIComponent(str));
    const arr = new Uint8Array(utf8.length);
    for (let i = 0; i < utf8.length; i += 1) {
        arr[i] = utf8.charCodeAt(i);
    }
    return arr;
}

function decodeUtf8(bytes) {
    if (textDecoder) {
        return textDecoder.decode(bytes);
    }
    let str = '';
    for (let i = 0; i < bytes.length; i += 1) {
        str += String.fromCharCode(bytes[i]);
    }
    try {
        return decodeURIComponent(escape(str));
    } catch {
        return str;
    }
}

export function cleanQrisString(raw) {
    return String(raw || '').replace(/[\x00-\x1f\x7f]+/g, '').trim();
}

export function calculateCrc16Ccitt(payloadWithoutCrc) {
    const bytes = encodeUtf8(String(payloadWithoutCrc || ''));
    let crc = 0xFFFF;
    for (let i = 0; i < bytes.length; i += 1) {
        crc ^= bytes[i] << 8;
        for (let j = 0; j < 8; j += 1) {
            crc = crc & 0x8000 ? ((crc << 1) ^ 0x1021) & 0xFFFF : (crc << 1) & 0xFFFF;
        }
    }
    return crc.toString(16).toUpperCase().padStart(4, '0');
}

export function parseEmvcoTlv(raw) {
    const bytes = encodeUtf8(String(raw || ''));
    const tags = {};
    const order = [];
    let offset = 0;

    while (offset + 4 <= bytes.length) {
        const tag = String.fromCharCode(bytes[offset], bytes[offset + 1]);
        const lenStr = String.fromCharCode(bytes[offset + 2], bytes[offset + 3]);

        if (!/^\d{2}$/.test(tag)) {
            return { tags: {}, order: [], validStructure: false, error: t('qris.malformed_tag', 'Malformed TLV tag at byte :offset', { offset }) };
        }
        if (!/^\d{2}$/.test(lenStr)) {
            return { tags: {}, order: [], validStructure: false, error: t('qris.malformed_length', 'Malformed TLV length at byte :offset', { offset }) };
        }

        const len = parseInt(lenStr, 10);
        offset += 4;

        if (offset + len > bytes.length) {
            return { tags: {}, order: [], validStructure: false, error: t('qris.truncated_value', 'Truncated TLV value for tag :tag', { tag }) };
        }

        tags[tag] = decodeUtf8(bytes.subarray(offset, offset + len));
        order.push(tag);
        offset += len;
    }

    if (offset !== bytes.length) {
        return { tags: {}, order: [], validStructure: false, error: t('qris.trailing_bytes', 'Trailing bytes in EMVCo TLV payload') };
    }

    return { tags, order, validStructure: order.length > 0, error: null };
}

export function resolveAcquirerLabel(domain) {
    const upper = String(domain || '').trim().toUpperCase();
    if (!upper) {
        return null;
    }
    for (const [needle, label] of ACQUIRER_MAP) {
        if (upper.includes(needle)) {
            return label;
        }
    }
    return domain;
}

export function parseEmvcoQris(rawInput) {
    const raw = cleanQrisString(rawInput);
    const result = {
        raw,
        valid: false,
        crcValid: false,
        payloadFormat: null,
        poiMethod: null,
        poiLabel: null,
        merchantName: null,
        merchantCity: null,
        postalCode: null,
        countryCode: null,
        currencyCode: null,
        mcc: null,
        amount: null,
        acquirerDomain: null,
        acquirerLabel: null,
        merchantPan: null,
        merchantId: null,
        nmid: null,
        criteria: null,
        crcProvided: null,
        crcComputed: null,
        accounts: [],
        error: null,
    };

    if (!raw) {
        result.error = t('qris.empty_string', 'QRIS string is empty.');
        return result;
    }
    if (!raw.startsWith('000201')) {
        result.error = t('qris.missing_header', 'Must start with EMVCo QRIS header (000201).');
        return result;
    }

    const tlv = parseEmvcoTlv(raw);
    if (!tlv.validStructure) {
        result.error = tlv.error || t('qris.malformed_format', 'Malformed EMVCo TLV format.');
        return result;
    }

    const { tags } = tlv;
    result.payloadFormat = tags['00'] || null;
    result.poiMethod = tags['01'] || null;
    if (result.poiMethod === '11') {
        result.poiLabel = t('qris.static_poi', 'Static QRIS (11)');
    } else if (result.poiMethod === '12') {
        result.poiLabel = t('qris.dynamic_poi', 'Dynamic QRIS (12)');
    }

    result.mcc = tags['52'] || null;
    result.currencyCode = tags['53'] || null;
    result.amount = tags['54'] || null;
    result.countryCode = tags['58'] || null;
    result.merchantName = tags['59'] ? (tags['59'].trim() || null) : null;
    result.merchantCity = tags['60'] ? (tags['60'].trim() || null) : null;
    result.postalCode = tags['61'] || null;
    result.crcProvided = tags['63'] ? tags['63'].toUpperCase() : null;

    const crcIdx = raw.lastIndexOf('6304');
    if (crcIdx !== -1 && raw.length === crcIdx + 8 && result.crcProvided) {
        result.crcComputed = calculateCrc16Ccitt(raw.slice(0, crcIdx + 4));
        result.crcValid = result.crcComputed === result.crcProvided;
    }

    for (let tagNum = 26; tagNum <= 51; tagNum += 1) {
        const tagKey = String(tagNum);
        if (!tags[tagKey]) {
            continue;
        }
        const subTlv = parseEmvcoTlv(tags[tagKey]);
        if (!subTlv.validStructure) {
            continue;
        }
        const sub = subTlv.tags;
        const account = {
            tag: tagKey,
            domain: sub['00'] || null,
            acquirer: resolveAcquirerLabel(sub['00'] || null),
            pan: sub['01'] || null,
            merchantId: sub['02'] || null,
            criteria: sub['03'] || null,
        };
        result.accounts.push(account);

        if (!result.acquirerDomain && account.domain && tagNum < 51) {
            result.acquirerDomain = account.domain;
            result.acquirerLabel = account.acquirer;
        }
        if (!result.merchantPan && account.pan) {
            result.merchantPan = account.pan;
        }
        if (!result.merchantId && account.merchantId) {
            result.merchantId = account.merchantId;
        }
        if (!result.criteria && account.criteria) {
            result.criteria = account.criteria;
        }
        if (tagNum === 51 && account.merchantId) {
            result.nmid = account.merchantId;
        }
    }

    if (!result.acquirerDomain && result.accounts.length > 0) {
        result.acquirerDomain = result.accounts[0].domain;
        result.acquirerLabel = result.accounts[0].acquirer;
    }
    if (!result.nmid) {
        result.nmid = result.merchantId || result.merchantPan;
    }

    if (result.accounts.length === 0) {
        result.error = t('qris.missing_merchant_account', 'Missing Merchant Account Information tags (26-51).');
        return result;
    }
    if (!result.merchantName) {
        result.error = t('qris.missing_merchant_name', 'Missing Merchant Name tag (59).');
        return result;
    }
    if (!result.crcValid) {
        result.error = t('qris.invalid_crc', 'Invalid CRC-16 checksum (Tag 63).');
        return result;
    }

    result.valid = true;
    return result;
}
