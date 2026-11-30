import maplibregl from 'maplibre-gl';
import { escapeHtml, sanitizeInternalUrl } from './globe-core.js';
import { normalizeMode } from './vehicle-markers.js';
import { t, translateStatus } from '../ui/i18n.js';

function metric(value, digits, suffix) {
    return value != null && Number.isFinite(Number(value)) ? Number(value).toFixed(digits) + suffix : '-';
}

export function bindVehiclePopup(marker, initialFrame = {}) {
    const markerElement = marker.getElement();
    const popup = new maplibregl.Popup({
        offset: 18,
        className: 'fc-vehicle-map-popup',
        padding: markerElement.closest('.cockpit-map-canvas') ? { top: 32 } : undefined,
    });
    let frame = initialFrame;
    marker.setPopup(popup);
    markerElement.setAttribute('aria-label', t('maps.vehicle.shipment_position', 'Shipment position'));
    markerElement.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            marker.togglePopup();
        }
    });

    const render = () => {
        const mode = normalizeMode(frame.transport_mode || frame.mode);
        const modeLabel = t(`maps.mode.${mode}`, mode);
        const route = frame.route || frame.corridor || '';
        const title = frame.tracking_number || frame.manifest_number || frame.title || t('maps.vehicle.shipment_position', 'Shipment position');
        const status = translateStatus(frame.status || frame.cargo_status || '');
        const carrier = frame.carrier_name || frame.carrier;
        const fraction = frame.fraction ?? (frame.step && frame.total_steps ? frame.step / frame.total_steps : null);
        const progress = frame.progress_pct ?? (fraction !== null ? fraction * 100 : null);
        const pct = progress != null ? Math.max(0, Math.min(100, Math.round(progress))) : null;
        const coord = [frame.latitude ?? frame.lat, frame.longitude ?? frame.lng].map((v) => metric(v, 4, '°')).join(', ');
        const source = frame.location_source || t(`maps.vehicle.position_sources.${frame.position_source}`, t('maps.vehicle.position', 'Position'));
        const link = sanitizeInternalUrl(frame.detail_url);
        popup.setHTML('<div class="fc-map-popup fc-vehicle-popup">' +
            '<strong>' + escapeHtml(title) + '</strong>' +
            (route ? '<p>' + escapeHtml(route) + '</p>' : '') +
            '<p>' + escapeHtml([modeLabel, carrier].filter(Boolean).join(' · ')) + '</p>' +
            (status ? '<span class="fc-badge fc-badge-cyan">' + escapeHtml(status) + '</span>' : '') +
            '<dl><dt>' + escapeHtml(t('maps.vehicle.speed', 'Speed')) + '</dt><dd>' + metric(frame.speed ?? frame.speed_kmh ?? frame.speed_knots, 1, mode === 'TRUCK' ? ' km/h' : ' kts') +
            '</dd><dt>' + escapeHtml(t('maps.vehicle.heading', 'Heading')) + '</dt><dd>' + metric(frame.heading_degrees ?? frame.heading, 0, '°') +
            '</dd><dt>' + escapeHtml(source) + '</dt><dd>' + coord + '</dd></dl>' +
            (pct === null ? '' : '<progress aria-label="' + escapeHtml(t('maps.vehicle.shipment_progress', 'Shipment progress')) + '" max="100" value="' + pct + '"></progress> ' + pct + '%') +
            (link ? '<a class="fc-btn fc-btn-primary" href="' + escapeHtml(link) + '">' + escapeHtml(t('maps.vehicle.view_shipment', 'View Shipment')) + '</a>' : '') +
            '</div>');
    };
    popup.on('open', render);
    return (data) => {
        frame = { ...frame, ...data };
        if (popup.isOpen()) render();
    };
}
