const ASEAN_ISO3_MAP = {
    IDN: 'ID', SGP: 'SG', MYS: 'MY', THA: 'TH', VNM: 'VN',
    PHL: 'PH', MMR: 'MM', KHM: 'KH', LAO: 'LA', BRN: 'BN',
};

const ASEAN_COUNTRY_LIST = 'IDN,SGP,MYS,THA,VNM,PHL,MMR,KHM,LAO,BRN';
const NOMINATIM_COUNTRIES = 'id,sg,my,th,vn,ph,mm,kh,la,bn';

export function normalizeAseanResult(raw) {
    if (!raw || typeof raw !== 'object') {
        return null;
    }
    const lat = Number(raw.lat ?? raw.y);
    const lng = Number(raw.lng ?? raw.lon ?? raw.x);
    if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
        return null;
    }
    const codeRaw = String(raw.countryCode || raw.country_code || raw.country || '').trim().toUpperCase();
    const countryCode = ASEAN_ISO3_MAP[codeRaw] || (codeRaw.length === 2 ? codeRaw : null);
    const label = String(raw.label || raw.display_name || raw.address || '').trim();
    if (!label) {
        return null;
    }
    return { label, lat, lng, countryCode };
}

async function geocodeEsri(query, signal) {
    const url = 'https://geocode.arcgis.com/arcgis/rest/services/World/GeocodeServer/findAddressCandidates' +
        `?f=json&maxLocations=5&countryCode=${ASEAN_COUNTRY_LIST}&singleLine=${encodeURIComponent(query)}`;
    const resp = await fetch(url, { headers: { Accept: 'application/json' }, signal });
    if (!resp.ok) {
        throw new Error(`Esri Geocode HTTP ${resp.status}`);
    }
    const data = await resp.json();
    return (data?.candidates || [])
        .map((cand) => normalizeAseanResult({
            label: cand.address,
            lat: cand.location?.y,
            lng: cand.location?.x,
            countryCode: cand.attributes?.Country || cand.attributes?.country,
        }))
        .filter(Boolean);
}

async function geocodeNominatim(query, signal) {
    const url = 'https://nominatim.openstreetmap.org/search' +
        `?format=json&addressdetails=1&limit=5&countrycodes=${NOMINATIM_COUNTRIES}&q=${encodeURIComponent(query)}`;
    const resp = await fetch(url, { headers: { Accept: 'application/json' }, signal });
    if (!resp.ok) {
        throw new Error(`Nominatim HTTP ${resp.status}`);
    }
    const rows = await resp.json();
    return (rows || [])
        .map((row) => normalizeAseanResult({
            label: row.display_name,
            lat: row.lat,
            lng: row.lon,
            countryCode: row.address?.country_code,
        }))
        .filter(Boolean);
}

async function geocodePhoton(query, signal) {
    const url = `https://photon.komoot.io/api/?limit=5&q=${encodeURIComponent(query)}`;
    const resp = await fetch(url, { headers: { Accept: 'application/json' }, signal });
    if (!resp.ok) {
        throw new Error(`Photon HTTP ${resp.status}`);
    }
    const payload = await resp.json();
    return (payload?.features || [])
        .map((feat) => {
            const p = feat.properties || {};
            const coords = feat.geometry?.coordinates || [];
            const label = [p.name, p.street, p.city || p.county || p.state, p.country].filter(Boolean).join(', ');
            return normalizeAseanResult({
                label,
                lat: coords[1],
                lng: coords[0],
                countryCode: p.countrycode,
            });
        })
        .filter(Boolean);
}

export async function searchPlaces(query, options = {}) {
    const trimmed = String(query || '').trim();
    if (trimmed.length < 3) {
        return [];
    }
    const signal = options.signal;

    for (const provider of [geocodeEsri, geocodeNominatim, geocodePhoton]) {
        try {
            const matches = await provider(trimmed, signal);
            if (matches.length > 0) {
                return matches;
            }
        } catch (err) {
            if (err?.name === 'AbortError') {
                throw err;
            }
        }
    }
    return [];
}

export async function reverseGeocode(lat, lng) {
    const numLat = Number(lat);
    const numLng = Number(lng);
    if (!Number.isFinite(numLat) || !Number.isFinite(numLng)) {
        return null;
    }

    try {
        const esriUrl = 'https://geocode.arcgis.com/arcgis/rest/services/World/GeocodeServer/reverseGeocode' +
            `?f=json&location=${encodeURIComponent(`${numLng},${numLat}`)}`;
        const resp = await fetch(esriUrl, { headers: { Accept: 'application/json' } });
        if (resp.ok) {
            const data = await resp.json();
            const addr = data?.address;
            if (addr) {
                const label = addr.Match_addr || addr.LongLabel || addr.Address || null;
                const rawCode = String(addr.CountryCode || '').toUpperCase();
                return {
                    label,
                    lat: numLat,
                    lng: numLng,
                    countryCode: ASEAN_ISO3_MAP[rawCode] || (rawCode.length === 2 ? rawCode : null),
                };
            }
        }
    } catch { /* fall through to Nominatim */ }

    try {
        const nomUrl = `https://nominatim.openstreetmap.org/reverse?format=json&lat=${encodeURIComponent(numLat)}&lon=${encodeURIComponent(numLng)}`;
        const resp = await fetch(nomUrl, { headers: { Accept: 'application/json' } });
        if (resp.ok) {
            const data = await resp.json();
            return normalizeAseanResult({
                label: data?.display_name,
                lat: numLat,
                lng: numLng,
                countryCode: data?.address?.country_code,
            });
        }
    } catch { /* ignore reverse geocode network errors */ }

    return null;
}

export function attachGeocoderInput({ inputEl, resultsEl, onSelect, debounceMs = 400 } = {}) {
    const input = typeof inputEl === 'string' ? document.getElementById(inputEl) : inputEl;
    const results = typeof resultsEl === 'string' ? document.getElementById(resultsEl) : resultsEl;
    if (!input || !results || input.dataset.autocompleteBound === '1') {
        return () => {};
    }
    input.dataset.autocompleteBound = '1';

    let debounceTimer = null;
    let latestReqId = 0;
    let currentMatches = [];
    let activeIndex = -1;

    const hideResults = () => results.classList.add('d-none');

    const selectSuggestion = (match) => {
        if (!match) return;
        input.value = match.label;
        currentMatches = [];
        activeIndex = -1;
        hideResults();
        if (typeof onSelect === 'function') {
            onSelect(match);
        }
    };

    const refreshHighlight = () => {
        results.querySelectorAll('button.fc-geocode-item').forEach((btn, idx) => {
            btn.classList.toggle('active', idx === activeIndex);
        });
    };

    const renderSuggestions = (matches) => {
        currentMatches = matches;
        activeIndex = matches.length > 0 ? 0 : -1;
        if (matches.length === 0) {
            results.innerHTML = '<div class="fc-geocode-item text-xs text-ink-muted">No exact match found. Try a nearby city/street, or click directly on the map to pin your location.</div>';
            results.classList.remove('d-none');
            return;
        }
        results.innerHTML = '';
        matches.forEach((m, idx) => {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = `fc-geocode-item fc-geocode-item-action text-xs py-2${idx === activeIndex ? ' active' : ''}`;
            item.textContent = m.label;
            item.addEventListener('click', () => selectSuggestion(m));
            results.appendChild(item);
        });
        results.classList.remove('d-none');
    };

    const fetchSuggestions = async (query, autoPickFirst) => {
        const trimmed = String(query || '').trim();
        if (trimmed.length < 3) {
            currentMatches = [];
            activeIndex = -1;
            hideResults();
            return;
        }
        const reqId = ++latestReqId;
        results.innerHTML = '<div class="fc-geocode-item text-xs text-ink-muted">Searching suggestions...</div>';
        results.classList.remove('d-none');

        try {
            const matches = await searchPlaces(trimmed);
            if (reqId !== latestReqId) return;
            if (autoPickFirst && matches.length > 0) {
                selectSuggestion(matches[0]);
                return;
            }
            renderSuggestions(matches);
        } catch {
            if (reqId !== latestReqId) return;
            currentMatches = [];
            activeIndex = -1;
            results.innerHTML = '<div class="fc-geocode-item text-xs text-amber-glow">Address search is temporarily busy. Click directly on the map to pin your exact location.</div>';
            results.classList.remove('d-none');
        }
    };

    const handleInput = () => {
        if (debounceTimer) clearTimeout(debounceTimer);
        const query = input.value;
        if (query.trim().length < 3) {
            currentMatches = [];
            activeIndex = -1;
            hideResults();
            return;
        }
        debounceTimer = setTimeout(() => fetchSuggestions(query, false), debounceMs);
    };

    const handleKeydown = (ev) => {
        if (ev.key === 'ArrowDown' && currentMatches.length > 0) {
            ev.preventDefault();
            activeIndex = (activeIndex + 1) % currentMatches.length;
            refreshHighlight();
        } else if (ev.key === 'ArrowUp' && currentMatches.length > 0) {
            ev.preventDefault();
            activeIndex = (activeIndex - 1 + currentMatches.length) % currentMatches.length;
            refreshHighlight();
        } else if (ev.key === 'Escape') {
            hideResults();
        } else if (ev.key === 'Enter') {
            ev.preventDefault();
            if (debounceTimer) clearTimeout(debounceTimer);
            if (currentMatches.length > 0) {
                selectSuggestion(currentMatches[activeIndex >= 0 ? activeIndex : 0]);
            } else {
                fetchSuggestions(input.value, true);
            }
        }
    };

    input.addEventListener('input', handleInput);
    input.addEventListener('keydown', handleKeydown);

    return () => {
        if (debounceTimer) clearTimeout(debounceTimer);
        input.removeEventListener('input', handleInput);
        input.removeEventListener('keydown', handleKeydown);
        delete input.dataset.autocompleteBound;
    };
}

if (typeof window !== 'undefined') {
    window.FastCargoGeocoder = {
        searchPlaces,
        reverseGeocode,
        normalizeAseanResult,
        attachGeocoderInput,
    };
}
