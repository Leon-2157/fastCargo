export function currentLocale() {
    if (typeof window !== 'undefined' && typeof window.__fcLocale === 'string' && window.__fcLocale) {
        return window.__fcLocale;
    }
    if (typeof document !== 'undefined' && document.documentElement?.lang) {
        return document.documentElement.lang.slice(0, 2).toLowerCase();
    }
    return 'en';
}

function resolveTranslation(dict, key) {
    if (!dict || typeof dict !== 'object' || typeof key !== 'string' || !key) {
        return undefined;
    }
    if (Object.prototype.hasOwnProperty.call(dict, key) && typeof dict[key] === 'string' && dict[key] !== '') {
        return dict[key];
    }
    if (!key.includes('.')) {
        return undefined;
    }
    let current = dict;
    for (const segment of key.split('.')) {
        if (!current || typeof current !== 'object' || !Object.prototype.hasOwnProperty.call(current, segment)) {
            return undefined;
        }
        current = current[segment];
    }
    return typeof current === 'string' && current !== '' ? current : undefined;
}

export function t(key, fallback = key, params = {}) {
    const dict = typeof window !== 'undefined' && window.__fcI18n && typeof window.__fcI18n === 'object'
        ? window.__fcI18n
        : {};
    const resolved = resolveTranslation(dict, key);
    let text = resolved !== undefined ? resolved : String(fallback);

    if (params && typeof params === 'object') {
        for (const [paramKey, paramValue] of Object.entries(params)) {
            text = text.replaceAll(`:${paramKey}`, String(paramValue ?? ''));
        }
    }

    return text;
}

export function translateStatus(rawStatus) {
    const raw = String(rawStatus ?? '').trim();
    if (!raw) return '';
    const normalized = raw.toUpperCase().replaceAll(' ', '_');
    const key = `status.${normalized}`;
    const fallback = raw.replaceAll('_', ' ');
    return t(key, fallback);
}

if (typeof window !== 'undefined') {
    window.FastCargoI18n = { t, currentLocale, translateStatus };
}
