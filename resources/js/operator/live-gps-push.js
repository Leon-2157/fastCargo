import { t } from '../ui/i18n.js';

function getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        || document.querySelector('input[name="_token"]')?.value
        || '';
}

export function initLiveGpsPush() {
    const buttons = document.querySelectorAll('[data-gps-push-url]');
    buttons.forEach((btn) => {
        if (btn.dataset.fcGpsBound === '1') {
            return;
        }
        btn.dataset.fcGpsBound = '1';

        const pushUrl = btn.getAttribute('data-gps-push-url');
        const labelEl = btn.querySelector('[data-gps-btn-label]') || btn;
        const indicatorEl = btn.parentElement?.querySelector('[data-gps-live-indicator]');
        const initialLabel = (labelEl.textContent || '').trim() || t('gps.broadcast', 'Broadcast My GPS');
        const initialTitle = btn.getAttribute('title') || '';
        const isCompactButton = initialLabel.toUpperCase() === 'GPS';
        let watchId = null;
        let lastSentAt = 0;
        let lastMeasuredAt = 0;
        let consecutiveFailures = 0;

        const stopWatch = (errorReason = '') => {
            if (watchId !== null && navigator.geolocation) {
                navigator.geolocation.clearWatch(watchId);
            }
            watchId = null;
            consecutiveFailures = 0;
            btn.setAttribute('aria-pressed', 'false');
            labelEl.textContent = initialLabel;
            indicatorEl?.classList.add('hidden');
            if (errorReason) {
                btn.title = errorReason;
            } else if (initialTitle) {
                btn.title = initialTitle;
            } else {
                btn.removeAttribute('title');
            }
        };

        const sendCoordinates = async (pos) => {
            if (!btn.isConnected) {
                stopWatch();
                return;
            }
            const now = Date.now();
            const measuredAt = Math.trunc(pos.timestamp);
            if (!Number.isFinite(measuredAt) || measuredAt <= lastMeasuredAt || now - lastSentAt < 10000) {
                return;
            }
            lastSentAt = now;
            lastMeasuredAt = measuredAt;

            const speedMs = typeof pos.coords.speed === 'number' && pos.coords.speed >= 0 ? pos.coords.speed : 0;
            const speedKnots = Number((speedMs * 1.94384).toFixed(2));
            const heading = typeof pos.coords.heading === 'number' && pos.coords.heading >= 0 ? pos.coords.heading : 0;

            try {
                const resp = await fetch(pushUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': getCsrfToken(),
                    },
                    body: JSON.stringify({
                        measured_at_ms: measuredAt,
                        latitude: pos.coords.latitude,
                        longitude: pos.coords.longitude,
                        speed_knots: speedKnots,
                        heading_degrees: heading,
                    }),
                });
                if (!resp.ok) {
                    const errPayload = await resp.json().catch(() => ({}));
                    const reason = errPayload?.message || `HTTP ${resp.status}`;
                    consecutiveFailures += 1;
                    if ((resp.status >= 400 && resp.status < 500) || consecutiveFailures >= 3) {
                        stopWatch(reason);
                    }
                    return;
                }
                consecutiveFailures = 0;
            } catch {
                consecutiveFailures += 1;
                if (consecutiveFailures >= 5) {
                    stopWatch(t('gps.network_stopped', 'GPS broadcast stopped due to network errors.'));
                }
            }
        };

        btn.addEventListener('fastcargo:gps-dispose', () => stopWatch());
        btn.addEventListener('click', () => {
            if (watchId !== null) {
                stopWatch();
                return;
            }
            if (!navigator.geolocation || !pushUrl) {
                labelEl.textContent = isCompactButton ? 'N/A' : t('gps.unavailable', 'GPS Unavailable');
                btn.title = t('gps.unavailable', 'GPS Unavailable');
                return;
            }

            btn.setAttribute('aria-pressed', 'true');
            labelEl.textContent = isCompactButton ? t('gps.stop_short', 'Stop') : t('gps.stop', 'Stop GPS');
            indicatorEl?.classList.remove('hidden');
            lastSentAt = 0;
            consecutiveFailures = 0;

            watchId = navigator.geolocation.watchPosition(
                sendCoordinates,
                () => stopWatch(t('gps.unavailable', 'GPS Unavailable')),
                { enableHighAccuracy: true, maximumAge: 5000, timeout: 10000 }
            );
        });
    });
}

