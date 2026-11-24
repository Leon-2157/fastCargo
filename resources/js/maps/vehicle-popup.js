import maplibregl from 'maplibre-gl';
import { escapeHtml, sanitizeInternalUrl } from './globe-core.js';
import { normalizeMode } from './vehicle-markers.js';

function metric(value, digits, suffix) {
    return value != null && Number.isFinite(Number(value)) ? Number(value).toFixed(digits) + suffix : '—';
}

export function bindVehiclePopup(marker, initialFrame = {}) {
    const popup = new maplibregl.Popup({ offset: 18 });
    const indonesian = document.documentElement.lang.startsWith('id');
    let frame = initialFrame;
    marker.setPopup(popup);
    marker.getElement().setAttribute('aria-label', indonesian ? 'Posisi kiriman' : 'Shipment position');
    marker.getElement().addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            marker.togglePopup();
        }
    });

    const render = () => {
        const mode = normalizeMode(frame.transport_mode || frame.mode);
        const route = frame.route || frame.corridor || '';
        const title = frame.tracking_number || frame.manifest_number || frame.title || (indonesian ? 'Posisi kiriman' : 'Shipment position');
        const status = String(frame.status || frame.cargo_status || '').replaceAll('_', ' ');
        const carrier = frame.carrier_name || frame.carrier;
        const fraction = frame.fraction ?? (frame.step && frame.total_steps ? frame.step / frame.total_steps : null);
        const progress = frame.progress_pct ?? (fraction !== null ? fraction * 100 : null);
        const pct = progress != null ? Math.max(0, Math.min(100, Math.round(progress))) : null;
        const coord = [frame.latitude ?? frame.lat, frame.longitude ?? frame.lng].map((v) => metric(v, 4, '°')).join(', ');
        const link = sanitizeInternalUrl(frame.detail_url);
        popup.setHTML('<div class="fc-map-popup fc-vehicle-popup">' +
            '<strong>' + escapeHtml(title) + '</strong>' +
            (route ? '<p>' + escapeHtml(route) + '</p>' : '') +
            '<p>' + escapeHtml([mode, carrier].filter(Boolean).join(' · ')) + '</p>' +
            (status ? '<span class="fc-badge fc-badge-cyan">' + escapeHtml(status) + '</span>' : '') +
            '<dl><dt>' + (indonesian ? 'Kecepatan' : 'Speed') + '</dt><dd>' + metric(frame.speed ?? frame.speed_kmh ?? frame.speed_knots, 1, mode === 'TRUCK' ? ' km/h' : ' kts') +
            '</dd><dt>' + (indonesian ? 'Arah' : 'Heading') + '</dt><dd>' + metric(frame.heading_degrees ?? frame.heading, 0, '°') +
            '</dd><dt>GPS</dt><dd>' + coord + '</dd></dl>' +
            (pct === null ? '' : '<progress aria-label="' + (indonesian ? 'Progres kiriman' : 'Shipment progress') + '" max="100" value="' + pct + '"></progress> ' + pct + '%') +
            (link ? '<a class="fc-btn fc-btn-primary" href="' + escapeHtml(link) + '">' + (indonesian ? 'Lihat Detail' : 'View Shipment') + '</a>' : '') +
            '</div>');
    };
    popup.on('open', render);
    return (data) => {
        frame = { ...frame, ...data };
        if (popup.isOpen()) render();
    };
}
