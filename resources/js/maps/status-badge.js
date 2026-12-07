import { translateStatus } from '../ui/i18n.js';

const STATUS_TONE_MAP = {
    DELIVERED: 'emerald', COMPLETED: 'emerald', PAID_SETTLED: 'emerald', ARRIVED: 'emerald',
    CUSTOMS_CLEARED: 'emerald', GREEN_CLEARED: 'emerald', GREEN_CHANNEL: 'emerald', GREEN: 'emerald',
    IN_TRANSIT: 'cyan', DISPATCHED: 'cyan', BOOKED: 'cyan', PICKED_UP: 'cyan', GATE_IN: 'cyan', SAILING: 'cyan',
    ARRIVED_HUB: 'cyan', OUT_FOR_DELIVERY: 'cyan', HANDED_OVER: 'cyan', ASSIGNED: 'cyan',
    CUSTOMS: 'indigo', CUSTOMS_INSPECTION: 'indigo', MANIFESTED: 'indigo', SEALED: 'indigo', LOCKED_SEALED: 'indigo',
    PENDING: 'amber', UNPAID: 'amber', WEATHER_HOLD: 'amber', CUSTOMS_HOLD: 'amber',
    YELLOW_CHANNEL: 'amber', YELLOW: 'amber', REFUNDED: 'amber', PARTIALLY_PAID: 'amber',
    CANCELLED: 'crimson', FAILED: 'crimson', REJECTED: 'crimson', CLAIM_HOLD: 'crimson',
    BREACHED: 'crimson', RED_CHANNEL: 'crimson', RED: 'crimson', OVERDUE: 'crimson',
};

const TONE_BADGE_CLASSES = ['fc-badge-cyan', 'fc-badge-emerald', 'fc-badge-indigo', 'fc-badge-amber', 'fc-badge-crimson', 'fc-badge-slate'];
const TONE_DOT_CLASSES = {
    cyan: 'bg-cyan-glow',
    emerald: 'bg-emerald-glow',
    indigo: 'bg-indigo-glow',
    amber: 'bg-amber-glow',
    crimson: 'bg-crimson-glow',
    slate: 'bg-ink-muted',
};

export function resolveStatusTone(rawStatus) {
    const key = String(rawStatus || '').trim().toUpperCase().replace(/[\s-]+/g, '_');
    return STATUS_TONE_MAP[key] || 'slate';
}

export function updateStatusBadge(badge, rawStatus) {
    if (!badge || !rawStatus) return;
    const tone = resolveStatusTone(rawStatus);
    const text = translateStatus(rawStatus);
    TONE_BADGE_CLASSES.forEach((cls) => badge.classList.remove(cls));
    badge.classList.add(`fc-badge-${tone}`);
    const dot = badge.querySelector('.rounded-full');
    if (dot) {
        Object.values(TONE_DOT_CLASSES).forEach((cls) => dot.classList.remove(cls));
        dot.classList.add(TONE_DOT_CLASSES[tone] || 'bg-ink-muted');
        const labelSpan = dot.nextElementSibling;
        if (labelSpan) {
            labelSpan.textContent = text;
            return;
        }
        const span = document.createElement('span');
        span.textContent = text;
        badge.appendChild(span);
        return;
    }
    const innerSpan = badge.querySelector('span:last-child');
    if (innerSpan) innerSpan.textContent = text;
    else badge.textContent = text;
}

