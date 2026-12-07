import { t } from '../ui/i18n.js';

export function normalizeAseanResult(raw) {
    if (!raw || raw.lat == null || raw.lng == null) return null;
    const lat = Number(raw.lat);
    const lng = Number(raw.lng);
    const countryCode = raw.country_code ?? raw.countryCode;
    if (!Number.isFinite(lat) || !Number.isFinite(lng) || !countryCode) return null;
    return { ...raw, lat, lng, countryCode, title: raw.title || raw.label, countryName: raw.country_name || raw.countryName };
}

async function lookup(endpoint, params, signal) {
    const response = await fetch('/geo/' + endpoint + '?' + new URLSearchParams(params), {
        headers: { Accept: 'application/json' }, signal,
    });
    if (!response.ok) throw new Error(t('maps.geocoder.lookup_unavailable', 'Address lookup unavailable'));
    return response.json();
}

export async function searchPlaces(query, { signal, scope = 'customer_active' } = {}) {
    if (query.trim().length < 2) return [];
    const data = await lookup('search', { q: query, scope }, signal);
    const items = (data.items || []).map(normalizeAseanResult).filter(Boolean);
    return Object.assign(items, { blocked: data.blocked });
}

export async function reverseGeocode(lat, lng, { signal, scope = 'customer_active' } = {}) {
    const data = await lookup('reverse', { lat, lng, scope }, signal);
    return data.allowed ? normalizeAseanResult(data) : data;
}

export function attachGeocoderInput({ inputEl, resultsEl, onSelect, onInput, scope, countryCode, debounceMs = 220 } = {}) {
    const input = typeof inputEl === 'string' ? document.getElementById(inputEl) : inputEl;
    const result = typeof resultsEl === 'string' ? document.getElementById(resultsEl) : resultsEl;
    if (!input || !result || input.dataset.fcGeocoderBound) return;
    input.dataset.fcGeocoderBound = '1';
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', result.id);
    result.setAttribute('role', 'listbox');
    let timer;
    let pending;
    let options = [];
    let active = -1;

    const display = (visible) => {
        result.classList.toggle('hidden', !visible);
        result.classList.toggle('d-none', !visible);
        input.setAttribute('aria-expanded', String(visible));
        if (!visible) input.removeAttribute('aria-activedescendant');
    };
    const status = (message, suspended = false) => {
        const row = document.createElement('div');
        row.setAttribute('role', 'status');
        row.className = 'px-3 py-2 text-xs font-medium ' + (suspended ? 'text-amber-600' : 'text-ink-secondary');
        row.textContent = message;
        result.replaceChildren(row);
        if (result.parentElement) result.parentElement.setAttribute('aria-live', 'polite');
        display(true);
    };
    const select = (item) => {
        input.value = item.label;
        display(false);
        onSelect?.(item);
    };
    const render = (matches) => {
        result.replaceChildren();
        options = [];
        active = -1;
        if (matches.blocked) {
            const suspended = matches.blocked.state === 'SUSPENDED';
            status((suspended ? '⚠ ' : '🔒 ') + matches.blocked.message, suspended);
            return;
        }
        if (!matches.length) {
            status(t('maps.geocoder.no_matches', 'No matching addresses.'));
            return;
        }
        matches.forEach((item, index) => {
            const row = document.createElement('div');
            row.id = result.id + '-' + index;
            row.setAttribute('role', 'option');
            row.setAttribute('aria-selected', 'false');
            row.className = 'fc-geocoder-option';
            const text = document.createElement('span');
            const title = document.createElement('strong');
            title.textContent = item.title;
            text.append(title);
            if (item.subtitle) {
                const sub = document.createElement('span');
                sub.className = 'fc-geocoder-subtitle block text-xs text-ink-muted';
                sub.textContent = item.subtitle;
                text.append(sub);
            }
            const country = document.createElement('span');
            country.className = 'fc-badge fc-badge-cyan';
            country.textContent = item.countryName;
            row.append(text, country);
            row.addEventListener('pointerdown', (event) => event.preventDefault());
            row.addEventListener('click', () => select(item));
            result.append(row);
            options.push({ row, item });
        });
        if (options.length > 0) {
            active = 0;
            options[0].row.setAttribute('aria-selected', 'true');
            input.setAttribute('aria-activedescendant', options[0].row.id);
        }
        display(true);
    };

    input.addEventListener('input', () => {
        onInput?.(input.value);
        clearTimeout(timer);
        pending?.abort();
        options = [];
        active = -1;
        display(false);
        const query = input.value.trim();
        if (query.length < 2) return;
        timer = setTimeout(async () => {
            pending = new AbortController();
            const { signal } = pending;
            try {
                const matches = await searchPlaces(query, { signal, scope });
                if (!signal.aborted && document.activeElement === input) {
                    render(countryCode ? matches.filter((item) => item.countryCode === countryCode) : matches);
                }
            } catch (error) {
                if (!signal.aborted && document.activeElement === input) {
                    status(t('maps.geocoder.search_unavailable', 'Address search unavailable.'));
                }
            }
        }, debounceMs);
    });

    input.addEventListener('keydown', (event) => {
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            pending?.abort();
            clearTimeout(timer);
            display(false);
        } else if (event.key === 'Enter' && options.length > 0 && input.getAttribute('aria-expanded') === 'true') {
            event.preventDefault();
            const chosen = options[active >= 0 ? active : 0];
            if (chosen) select(chosen.item);
        } else if (options.length && ['ArrowUp', 'ArrowDown'].includes(event.key)) {
            event.preventDefault();
            const direction = event.key === 'ArrowUp' ? -1 : 1;
            active = (active + direction + options.length) % options.length;
            options.forEach(({ row }, index) => row.setAttribute('aria-selected', String(index === active)));
            input.setAttribute('aria-activedescendant', options[active].row.id);
            options[active].row.scrollIntoView({ block: 'nearest' });
            display(true);
        }
    });
    input.addEventListener('blur', () => display(false));
    display(false);
}

if (typeof window !== 'undefined') {
    window.FastCargoGeocoder = { searchPlaces, reverseGeocode, normalizeAseanResult, attachGeocoderInput };
}
