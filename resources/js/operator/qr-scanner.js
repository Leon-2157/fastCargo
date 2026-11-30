import { t, translateStatus } from '../ui/i18n.js';

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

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

    const lookupUrl = root.getAttribute('data-lookup-url');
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

    const stopCamera = () => {
        scanning = false;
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
        let html = b.detail_url
            ? `<a href="${escapeHtml(b.detail_url)}" class="fc-btn fc-btn-secondary min-h-[38px] px-3 py-1.5 text-xs font-semibold">${escapeHtml(t('qr.open_detail', 'Open Detail'))}</a>`
            : '';

        actions.forEach((act, idx) => {
            if (act.method === 'GET') {
                html += `<a href="${escapeHtml(act.url)}" class="fc-btn fc-btn-primary min-h-[38px] px-3 py-1.5 text-xs font-semibold">${escapeHtml(act.label)}</a>`;
            } else {
                html += `<button type="button" data-qr-action-idx="${idx}" class="fc-btn fc-btn-primary min-h-[38px] px-3 py-1.5 text-xs font-semibold cursor-pointer">${escapeHtml(act.label)}</button>`;
            }
        });
        actionsWrap.innerHTML = html;

        actionsWrap.querySelectorAll('[data-qr-action-idx]').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const act = actions[Number(btn.getAttribute('data-qr-action-idx'))];
                if (!act) return;
                btn.disabled = true;
                try {
                    const resp = await fetch(act.url, {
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
        if (!lookupUrl || !code) return;
        if (statusText) statusText.textContent = t('qr.looking_up', 'Looking up :code...', { code });
        try {
            const resp = await fetch(`${lookupUrl}?code=${encodeURIComponent(code)}`, {
                headers: { 'Accept': 'application/json' },
            });
            const data = await resp.json();
            if (!resp.ok || !data.success) {
                showError(data.message || t('qr.lookup_failed', 'Lookup failed.'));
                return;
            }
            renderResult(data);
            if (statusText) statusText.textContent = t('qr.matched', 'Matched :code', { code: data.booking?.tracking_number || code });
        } catch {
            showError(t('qr.network_error', 'Network error while looking up waybill.'));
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
        try {
            if (statusText) statusText.textContent = t('qr.starting_camera', 'Starting camera...');
            const jsQR = await loadJsQrLibrary();
            stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            if (video) {
                video.srcObject = stream;
                await video.play();
                video.classList.remove('hidden');
            }
            placeholder?.classList.add('hidden');
            scanning = true;
            lastScanned = '';
            if (statusText) statusText.textContent = t('qr.scanning', 'Scanning QR...');
            tickScan(jsQR);
        } catch {
            showError(t('qr.camera_denied', 'Camera permission denied or device unavailable. Use manual input.'));
            stopCamera();
        }
    });

    stopBtn?.addEventListener('click', stopCamera);
    modal.addEventListener('hidden.bs.modal', stopCamera);

    manualForm?.addEventListener('submit', (ev) => {
        ev.preventDefault();
        const code = manualInput?.value.trim() || '';
        if (code) runLookup(code);
    });
}

