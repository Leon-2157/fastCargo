import { copyToClipboard } from '../ui/clipboard.js';
import * as qrisModule from '../qris/decoder.js';

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function bindCopyButton(btn, getText, baseClass, copiedLabel = 'Copied') {
    if (!btn || btn.dataset.fcBound === '1') return;
    btn.dataset.fcBound = '1';
    btn.addEventListener('click', async () => {
        try {
            const text = await getText();
            if (!text || !(await copyToClipboard(text))) return;
            const orig = btn.innerHTML;
            const successClass = baseClass.replace(/btn-(outline-)?(primary|secondary)/, 'btn-success');
            btn.className = successClass.includes('btn-success') ? successClass : `${baseClass} btn-success`;
            btn.innerHTML = `<i class="fas fa-check me-1"></i> ${copiedLabel}`;
            setTimeout(() => {
                btn.className = baseClass;
                btn.innerHTML = orig;
            }, 2000);
        } catch (err) {
            console.error(err);
        }
    });
}

export function initPaymentSettings(ctx = {}) {
    const csrfToken = ctx.csrfToken || '';
    const qrPreviewUrl = ctx.qrPreviewUrl || '/settings/payment/qr-preview';
    const revealSecretUrl = ctx.revealSecretUrl || '/settings/payment/reveal-secret';
    const webhookTestUrl = ctx.webhookTestUrl || '/settings/payment/webhook-test';

    const btnToggleSecret = document.getElementById('btn-toggle-payg-secret');
    const btnCopySecret = document.getElementById('btn-copy-payg-secret');
    const paygSecretInput = document.getElementById('payg_secret');
    const iconToggleSecret = document.getElementById('icon-toggle-payg-secret');
    const btnCopyWebhook = document.getElementById('btn-copy-payg-webhook');
    const paygWebhookInput = document.getElementById('payg_webhook_url');

    const staticQrTextarea = document.getElementById('payg_sgpay_static_qr');
    const qrPreviewFrame = document.getElementById('qris-preview-frame');
    const qrisDropzone = document.getElementById('qris-dropzone');
    const qrisImageInput = document.getElementById('qris-image-input');
    const qrisDecodeStatus = document.getElementById('qris-decode-status');
    const badgeStaticQrState = document.getElementById('badge-static-qr-state');
    const previewCrcBadge = document.getElementById('preview-crc-badge');
    const previewMerchantName = document.getElementById('preview-merchant-name');
    const previewMerchantCity = document.getElementById('preview-merchant-city');
    const previewAcquirerNmid = document.getElementById('preview-acquirer-nmid');

    let cachedRevealedSecret = null;
    const getQris = () => window.FastCargoQris || qrisModule;
    const jsonHeaders = { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken };

    async function resolveActivePaygSecret() {
        const currentVal = paygSecretInput ? paygSecretInput.value.trim() : '';
        if (currentVal && !currentVal.startsWith('••••')) return currentVal;
        if (cachedRevealedSecret) return cachedRevealedSecret;

        const resp = await fetch(revealSecretUrl, { method: 'POST', headers: jsonHeaders, body: JSON.stringify({}) });
        if (!resp.ok) throw new Error('Could not load PayG secret.');
        const data = await resp.json();
        cachedRevealedSecret = data.secret || '';
        return cachedRevealedSecret;
    }

    if (btnToggleSecret && paygSecretInput && iconToggleSecret && btnToggleSecret.dataset.fcBound !== '1') {
        btnToggleSecret.dataset.fcBound = '1';
        btnToggleSecret.addEventListener('click', async () => {
            if (paygSecretInput.type === 'password') {
                if (paygSecretInput.value.trim().startsWith('••••')) {
                    try {
                        const realSecret = await resolveActivePaygSecret();
                        if (realSecret) paygSecretInput.value = realSecret;
                    } catch (err) {
                        console.error(err);
                    }
                }
                paygSecretInput.type = 'text';
                iconToggleSecret.className = 'fas fa-eye-slash';
            } else {
                paygSecretInput.type = 'password';
                iconToggleSecret.className = 'fas fa-eye';
            }
        });
    }

    if (paygSecretInput) bindCopyButton(btnCopySecret, resolveActivePaygSecret, 'btn btn-outline-primary');
    if (paygWebhookInput) bindCopyButton(btnCopyWebhook, () => paygWebhookInput.value, 'btn btn-primary', 'Copied!');

    function setDecodeBanner(variant, htmlMessage) {
        if (!qrisDecodeStatus) return;
        qrisDecodeStatus.className = `alert alert-${variant} border py-2 px-2 mt-2 mb-0`;
        qrisDecodeStatus.innerHTML = htmlMessage;
    }

    function renderEmptyQrPreview(message) {
        if (!qrPreviewFrame) return;
        const msg = escapeHtml(message || 'Upload your GoBiz / DANA / Bank QR poster or paste an EMVCo QRIS string.');
        qrPreviewFrame.innerHTML =
            '<div class="text-center text-muted py-3 px-2">' +
            '<i class="fas fa-qrcode fa-2x mb-2 opacity-50"></i>' +
            '<div class="small fw-semibold">No Static QRIS Configured</div>' +
            `<div class="text-muted" style="font-size: 11px;">${msg}</div></div>`;
    }

    function updateMerchantMetadataUi(rawValue) {
        const qris = getQris();
        const cleaned = qris.cleanQrisString(rawValue);
        if (!cleaned) {
            if (previewMerchantName) previewMerchantName.textContent = '—';
            if (previewMerchantCity) previewMerchantCity.textContent = '—';
            if (previewAcquirerNmid) previewAcquirerNmid.textContent = '—';
            if (previewCrcBadge) {
                previewCrcBadge.className = 'badge bg-secondary';
                previewCrcBadge.textContent = 'CRC-16 Unconfigured';
            }
            if (badgeStaticQrState) {
                badgeStaticQrState.className = 'badge bg-secondary';
                badgeStaticQrState.textContent = 'Not Set';
            }
            return null;
        }

        const parsed = qris.parseEmvcoQris(cleaned);
        if (previewMerchantName) previewMerchantName.textContent = parsed.merchantName || '—';
        if (previewMerchantCity) previewMerchantCity.textContent = parsed.merchantCity || '—';
        if (previewAcquirerNmid) {
            const acq = parsed.acquirerLabel || parsed.acquirerDomain || '';
            const nmid = parsed.nmid || '';
            previewAcquirerNmid.textContent = acq && nmid ? `${acq} · ${nmid}` : (acq || nmid || '—');
        }
        if (previewCrcBadge) {
            previewCrcBadge.className = `badge ${parsed.crcValid && parsed.valid ? 'bg-success' : 'bg-danger'}`;
            previewCrcBadge.innerHTML = parsed.crcValid && parsed.valid
                ? '<i class="fas fa-check-circle me-1"></i> CRC-16 Valid'
                : '<i class="fas fa-exclamation-triangle me-1"></i> CRC-16 Invalid';
        }
        if (badgeStaticQrState) {
            badgeStaticQrState.className = parsed.valid ? 'badge bg-success' : 'badge bg-danger';
            badgeStaticQrState.textContent = parsed.valid ? 'Ready to Save' : 'Invalid';
        }
        return parsed;
    }

    async function refreshServerQrSvgPreview(rawValue) {
        const cleaned = getQris().cleanQrisString(rawValue);
        if (!cleaned) {
            renderEmptyQrPreview();
            return;
        }
        try {
            const resp = await fetch(qrPreviewUrl, { method: 'POST', headers: jsonHeaders, body: JSON.stringify({ qris: cleaned }) });
            const data = await resp.json();
            if (data.valid && data.svg && qrPreviewFrame) qrPreviewFrame.innerHTML = data.svg;
            else renderEmptyQrPreview(data.metadata?.error || 'Invalid EMVCo QRIS format or CRC-16 checksum.');
        } catch (err) {
            console.error('QR preview render error:', err);
        }
    }

    let previewTimer = null;
    if (staticQrTextarea && staticQrTextarea.dataset.fcBound !== '1') {
        staticQrTextarea.dataset.fcBound = '1';
        staticQrTextarea.addEventListener('input', () => {
            const parsed = updateMerchantMetadataUi(staticQrTextarea.value);
            clearTimeout(previewTimer);
            previewTimer = setTimeout(() => refreshServerQrSvgPreview(staticQrTextarea.value), 260);
            if (parsed?.raw && !parsed.valid) {
                setDecodeBanner('warning', `<i class="fas fa-exclamation-triangle me-1"></i> ${escapeHtml(parsed.error || 'Invalid EMVCo QRIS string.')}`);
            } else if (parsed?.valid && qrisDecodeStatus && !qrisDecodeStatus.classList.contains('d-none')) {
                setDecodeBanner('success', `<i class="fas fa-check-circle me-1"></i> Valid EMVCo QRIS detected (${escapeHtml(parsed.merchantName || 'Merchant')}). Click <strong>Save PayG Settings</strong> to apply.`);
            }
        });
    }

    async function handleQrImageFile(file) {
        if (!file) return;
        const isImage = (file.type && file.type.startsWith('image/')) || /\.(png|jpe?g|webp|gif|bmp)$/i.test(file.name || '');
        if (!isImage) {
            setDecodeBanner('warning', '<i class="fas fa-exclamation-triangle me-1"></i> Please select a valid image file (PNG, JPG, or WEBP).');
            return;
        }
        setDecodeBanner('light', '<i class="fas fa-spinner fa-spin me-1"></i> Decoding QR image locally in your browser...');
        try {
            const decoded = await getQris().decodeQrFromFile(file);
            if (staticQrTextarea) staticQrTextarea.value = decoded.rawText;
            const parsed = updateMerchantMetadataUi(decoded.rawText);
            await refreshServerQrSvgPreview(decoded.rawText);
            if (parsed?.valid) {
                const acq = parsed.acquirerLabel ? ` (${escapeHtml(parsed.acquirerLabel)})` : '';
                setDecodeBanner('success', `<i class="fas fa-check-circle me-1"></i> Decoded via <strong>${escapeHtml(decoded.method)}</strong>${acq}. Review merchant identity &amp; click <strong>Save PayG Settings</strong>.`);
            } else {
                setDecodeBanner('warning', `<i class="fas fa-exclamation-triangle me-1"></i> QR read via <strong>${escapeHtml(decoded.method)}</strong>, but EMVCo QRIS validation failed: ${escapeHtml(parsed?.error || 'Not an EMVCo QRIS code.')}`);
            }
        } catch (err) {
            setDecodeBanner('danger', `<i class="fas fa-times-circle me-1"></i> ${escapeHtml(err.message || 'Unable to decode QR code from image.')}`);
        }
    }

    if (qrisDropzone && qrisImageInput && qrisDropzone.dataset.fcBound !== '1') {
        qrisDropzone.dataset.fcBound = '1';
        qrisDropzone.addEventListener('click', () => qrisImageInput.click());
        qrisDropzone.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                qrisImageInput.click();
            }
        });
        qrisDropzone.addEventListener('dragover', (e) => { e.preventDefault(); qrisDropzone.classList.add('is-dragover'); });
        qrisDropzone.addEventListener('dragleave', () => qrisDropzone.classList.remove('is-dragover'));
        qrisDropzone.addEventListener('drop', (e) => {
            e.preventDefault();
            qrisDropzone.classList.remove('is-dragover');
            if (e.dataTransfer?.files?.[0]) handleQrImageFile(e.dataTransfer.files[0]);
        });
        qrisImageInput.addEventListener('change', () => {
            if (qrisImageInput.files?.[0]) handleQrImageFile(qrisImageInput.files[0]);
            qrisImageInput.value = '';
        });
    }

    const modalMacroDroidGuide = document.getElementById('modalMacroDroidGuide');
    const macrodroidSecretPreview = document.getElementById('macrodroid-secret-preview');
    if (modalMacroDroidGuide && macrodroidSecretPreview && modalMacroDroidGuide.dataset.fcBound !== '1') {
        modalMacroDroidGuide.dataset.fcBound = '1';
        modalMacroDroidGuide.addEventListener('show.bs.modal', async () => {
            try {
                macrodroidSecretPreview.textContent = (await resolveActivePaygSecret()) || '<configured payg_secret>';
            } catch {
                macrodroidSecretPreview.textContent = '<configured payg_secret>';
            }
        });
    }

    const macroUrlInput = document.getElementById('macrodroid-modal-url');
    const macroJsonEl = document.getElementById('macrodroid-json-template');
    if (macroUrlInput) bindCopyButton(document.getElementById('btn-copy-macrodroid-url'), () => macroUrlInput.value, 'btn btn-outline-primary');
    bindCopyButton(document.getElementById('btn-copy-macrodroid-secret'), resolveActivePaygSecret, 'btn btn-outline-secondary btn-sm py-0 px-2');
    if (macroJsonEl) bindCopyButton(document.getElementById('btn-copy-macrodroid-json'), () => macroJsonEl.textContent.trim(), 'btn btn-outline-primary btn-sm py-0 px-2');

    const dryrunText = document.getElementById('macrodroid-dryrun-text');
    const btnDryrun = document.getElementById('btn-run-macrodroid-dryrun');
    const dryrunResult = document.getElementById('macrodroid-dryrun-result');
    if (btnDryrun && dryrunText && dryrunResult && btnDryrun.dataset.fcBound !== '1') {
        btnDryrun.dataset.fcBound = '1';
        btnDryrun.addEventListener('click', async () => {
            const text = dryrunText.value.trim();
            if (!text) return;
            btnDryrun.disabled = true;
            dryrunResult.className = 'alert alert-light border py-2 px-3 small mb-0';
            dryrunResult.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Testing amount extraction...';
            try {
                const resp = await fetch(webhookTestUrl, {
                    method: 'POST',
                    headers: jsonHeaders,
                    body: JSON.stringify({ notification_text: text }),
                });
                const data = await resp.json();
                if (resp.ok && data.success) {
                    const variant = data.matching_invoices > 0 ? 'success' : 'info';
                    const matchBadge = data.matching_invoices > 0 ? ` <span class="badge bg-success ms-1">${Number(data.matching_invoices)} pending match</span>` : '';
                    dryrunResult.className = `alert alert-${variant} border py-2 px-3 small mb-0`;
                    dryrunResult.innerHTML = `<strong>IDR ${Number(data.amount).toLocaleString('id-ID')}</strong> extracted &mdash; ${escapeHtml(data.message || '')}${matchBadge}`;
                } else {
                    dryrunResult.className = 'alert alert-warning border py-2 px-3 small mb-0';
                    dryrunResult.textContent = data.message || 'Could not extract a positive IDR amount.';
                }
            } catch (err) {
                dryrunResult.className = 'alert alert-danger border py-2 px-3 small mb-0';
                dryrunResult.textContent = `Dry-run request failed: ${err.message}`;
            } finally {
                btnDryrun.disabled = false;
            }
        });
    }
}
