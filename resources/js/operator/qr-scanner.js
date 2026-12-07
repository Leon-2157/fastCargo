import { sameOriginUrl } from '../ui/same-origin-url.js';
import { t, translateStatus } from '../ui/i18n.js';

function getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        || document.querySelector('input[name="_token"]')?.value
        || '';
}

function loadJsQrLibrary() {
    if (typeof window.jsQR === 'function') {
        return Promise.resolve(window.jsQR);
    }
    return new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = '/assets/dashboard/js/jsQR.js';
        script.onload = () => (typeof window.jsQR === 'function' ? resolve(window.jsQR) : reject(new Error('jsQR missing')));
        script.onerror = () => reject(new Error('Failed to load jsQR.js'));
        document.head.appendChild(script);
    });
}

export function initOperatorQrScanner() {
    const root = document.getElementById('qrScannerRoot');
    const modal = document.getElementById('operatorQrScannerModal');
    if (!root || !modal || root.dataset.fcScannerBound === '1') {
        return;
    }
    root.dataset.fcScannerBound = '1';

    const lookupUrl = sameOriginUrl(root.getAttribute('data-lookup-url'));
    const video = document.getElementById('qrScannerVideo');
    const canvas = document.getElementById('qrScannerCanvas');
    const placeholder = document.getElementById('qrScannerCameraPlaceholder');
    const statusText = document.getElementById('qrScannerStatusText');
    const startBtn = document.getElementById('qrStartCameraBtn');
    const stopBtn = document.getElementById('qrStopCameraBtn');
    const manualForm = document.getElementById('qrManualLookupForm');
    const manualInput = document.getElementById('qrManualCodeInput');
    const errorEl = document.getElementById('qrLookupError');
    const resultEl = document.getElementById('qrLookupResult');

    let stream = null;
    let rafId = null;
    let scanning = false;
    let lastScanned = '';
    let cameraAttempt = 0;
    let lookupController;

    const stopCamera = () => {
        cameraAttempt++;
        scanning = false;
        if (startBtn) startBtn.disabled = false;
        if (rafId) {
            cancelAnimationFrame(rafId);
            rafId = null;
        }
        if (stream) {
            stream.getTracks().forEach((t) => t.stop());
            stream = null;
        }
        if (video) {
            video.srcObject = null;
            video.classList.add('hidden');
        }
        placeholder?.classList.remove('hidden');
        if (statusText) statusText.textContent = t('qr.camera_idle', 'Camera idle');
    };

    const showError = (msg) => {
        if (!errorEl) return;
        errorEl.textContent = msg;
        errorEl.classList.remove('hidden');
        resultEl?.classList.add('hidden');
    };

    const renderResult = (payload) => {
        errorEl?.classList.add('hidden');
        resultEl?.classList.remove('hidden');

        const b = payload.booking || {};
        const leg = payload.active_leg;
        document.getElementById('qrResTracking').textContent = b.tracking_number || '-';
        const tierLabel = b.service_tier ? t(`tier.${String(b.service_tier).toUpperCase()}`, b.service_tier) : '';
        document.getElementById('qrResCorridor').textContent = `${b.corridor || ''} (${tierLabel} · ${b.weight_kg || 0} kg)`;
        document.getElementById('qrResStatus').textContent = b.cargo_status ? translateStatus(b.cargo_status) : '-';
        const legInfoEl = document.getElementById('qrResLegInfo');
        const legLine = leg
            ? t('qr.leg_info', 'Leg #:seq :type (:segment) - :status', {
                seq: leg.sequence_order,
                type: leg.leg_type ? translateStatus(leg.leg_type) : '',
                segment: leg.segment,
                status: translateStatus(leg.status),
            })
            : t('qr.no_active_leg', 'No active leg at this hub.');
        if (legInfoEl) {
            legInfoEl.textContent = payload.blocked_reason ? `${legLine} | ${payload.blocked_reason}` : legLine;
        }

        const actionsWrap = document.getElementById('qrResActions');
        if (!actionsWrap) return;

        const actions = Array.isArray(payload.actions) ? payload.actions : [];
        const actionClass = 'fc-btn min-h-[38px] px-3 py-1.5 text-xs font-semibold';
        const detailUrl = sameOriginUrl(b.detail_url);
        actionsWrap.replaceChildren();
        if (detailUrl) {
            const detailLink = document.createElement('a');
            detailLink.href = detailUrl;
            detailLink.className = `${actionClass} fc-btn-secondary`;
            detailLink.textContent = t('qr.open_detail', 'Open Detail');
            actionsWrap.append(detailLink);
        }
        actions.forEach((action, index) => {
            const url = sameOriginUrl(action.url);
            if (!url || !['GET', 'POST'].includes(action.method)) return;
            const control = document.createElement(action.method === 'GET' ? 'a' : 'button');
            control.className = `${actionClass} fc-btn-primary`;
            control.textContent = action.label;
            if (action.method === 'GET') {
                control.href = url;
            } else {
                control.type = 'button';
                control.dataset.qrActionIdx = index;
            }
            actionsWrap.append(control);
        });

        actionsWrap.querySelectorAll('[data-qr-action-idx]').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const act = actions[Number(btn.getAttribute('data-qr-action-idx'))];
                const actionUrl = sameOriginUrl(act?.url);
                if (!actionUrl) return;
                btn.disabled = true;
                try {
                    const resp = await fetch(actionUrl, {
                        method: 'POST',
                        redirect: 'manual',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': getCsrfToken(),
                        },
                        body: JSON.stringify(act.payload || {}),
                    });
                    if (resp.type === 'opaqueredirect') {
                        // Preserve one-time Laravel session flash/error alerts for the full page reload.
                        window.location.reload();
                        return;
                    }
                    if (resp.ok) {
                        const resData = await resp.json().catch(() => ({}));
                        if (statusText && resData?.message) {
                            statusText.textContent = resData.message;
                        }
                        window.location.reload();
                    } else {
                        const err = await resp.json().catch(() => ({}));
                        showError(err.message || t('qr.action_failed', 'Action failed.'));
                    }
                } finally {
                    btn.disabled = false;
                }
            });
        });
    };

    const runLookup = async (code) => {
        if (!lookupUrl || !code || !modal.open) return;
        lookupController?.abort();
        const request = new AbortController();
        lookupController = request;
        const url = new URL(lookupUrl);
        url.searchParams.set('code', code);
        if (statusText) statusText.textContent = t('qr.looking_up', 'Looking up :code...', { code });
        try {
            const resp = await fetch(url, {
                headers: { Accept: 'application/json' },
                signal: request.signal,
            });
            const data = await resp.json();
            if (request.signal.aborted || !modal.open) return;
            if (!resp.ok || !data.success) {
                showError(data.message || t('qr.lookup_failed', 'Lookup failed.'));
                return;
            }
            renderResult(data);
            if (statusText) statusText.textContent = t('qr.matched', 'Matched :code', { code: data.booking?.tracking_number || code });
        } catch {
            if (!request.signal.aborted) showError(t('qr.network_error', 'Network error while looking up waybill.'));
        } finally {
            if (lookupController === request) lookupController = null;
        }
    };

    const tickScan = (jsQR) => {
        if (!scanning || !video || !canvas) return;
        if (video.readyState === video.HAVE_ENOUGH_DATA) {
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            const ctx = canvas.getContext('2d', { willReadFrequently: true });
            ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
            const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
            const code = jsQR(imageData.data, imageData.width, imageData.height, { inversionAttempts: 'dontInvert' });
            if (code && code.data && code.data !== lastScanned) {
                lastScanned = code.data;
                if (manualInput) manualInput.value = code.data;
                runLookup(code.data);
            }
        }
        rafId = requestAnimationFrame(() => tickScan(jsQR));
    };

    startBtn?.addEventListener('click', async () => {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            showError(t('qr.camera_unavailable', 'Camera unavailable in this browser; enter tracking code manually.'));
            return;
        }
        if (scanning || !modal.open) return;
        const attempt = ++cameraAttempt;
        startBtn.disabled = true;
        const stillOpen = () => attempt === cameraAttempt && modal.open && modal.isConnected;
        try {
            if (statusText) statusText.textContent = t('qr.starting_camera', 'Starting camera...');
            const jsQR = await loadJsQrLibrary();
            if (!stillOpen()) return;
            const opened = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            if (!stillOpen()) {
                opened.getTracks().forEach((track) => track.stop());
                return;
            }
            stream = opened;
            if (video) {
                video.srcObject = stream;
                await video.play();
                if (!stillOpen()) return;
                video.classList.remove('hidden');
            }
            placeholder?.classList.add('hidden');
            scanning = true;
            lastScanned = '';
            if (statusText) statusText.textContent = t('qr.scanning', 'Scanning QR...');
            tickScan(jsQR);
        } catch {
            if (stillOpen()) {
                showError(t('qr.camera_denied', 'Camera permission denied or device unavailable. Use manual input.'));
                stopCamera();
            }
        }
    });

    const stopScanner = () => {
        lookupController?.abort();
        stopCamera();
    };
    stopBtn?.addEventListener('click', stopCamera);
    modal.addEventListener('hidden.bs.modal', stopScanner);
    document.addEventListener('livewire:navigating', stopScanner, { once: true });

    manualForm?.addEventListener('submit', (ev) => {
        ev.preventDefault();
        const code = manualInput?.value.trim() || '';
        if (code) runLookup(code);
    });
}

