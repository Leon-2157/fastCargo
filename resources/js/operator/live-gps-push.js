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
        let watchId = null;
        let lastSentAt = 0;

        const stopWatch = () => {
            if (watchId !== null && navigator.geolocation) {
                navigator.geolocation.clearWatch(watchId);
            }
            watchId = null;
            btn.setAttribute('aria-pressed', 'false');
            labelEl.textContent = 'Broadcast My GPS';
            indicatorEl?.classList.add('hidden');
        };

        const sendCoordinates = async (pos) => {
            const now = Date.now();
            if (now - lastSentAt < 10000) {
                return;
            }
            lastSentAt = now;

            const speedMs = typeof pos.coords.speed === 'number' && pos.coords.speed >= 0 ? pos.coords.speed : 0;
            const speedKnots = Number((speedMs * 1.94384).toFixed(2));
            const heading = typeof pos.coords.heading === 'number' && pos.coords.heading >= 0 ? pos.coords.heading : 0;

            try {
                await fetch(pushUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': getCsrfToken(),
                    },
                    body: JSON.stringify({
                        latitude: pos.coords.latitude,
                        longitude: pos.coords.longitude,
                        speed_knots: speedKnots,
                        heading_degrees: heading,
                    }),
                });
            } catch {
                // Keep watcher active across brief network drops.
            }
        };

        btn.addEventListener('click', () => {
            if (watchId !== null) {
                stopWatch();
                return;
            }
            if (!navigator.geolocation || !pushUrl) {
                labelEl.textContent = 'GPS Unavailable';
                return;
            }

            btn.setAttribute('aria-pressed', 'true');
            labelEl.textContent = 'Stop GPS';
            indicatorEl?.classList.remove('hidden');
            lastSentAt = 0;

            watchId = navigator.geolocation.watchPosition(
                sendCoordinates,
                () => stopWatch(),
                { enableHighAccuracy: true, maximumAge: 5000, timeout: 10000 }
            );
        });
    });
}

