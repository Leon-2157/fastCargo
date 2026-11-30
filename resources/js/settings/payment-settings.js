import { copyToClipboard } from '../ui/clipboard.js';
import * as qrisModule from '../qris/decoder.js';
import { ALERT_TONES, escapeHtml } from './settings-helpers.js';
import { t } from '../ui/i18n.js';

function bindCopyButton(btn, getText, copiedLabel = null) {
    if (!btn || btn.dataset.fcBound === '1') return;
    btn.dataset.fcBound = '1';
    btn.addEventListener('click', async () => {
        try {
            const text = await getText();
            if (!text || !(await copyToClipboard(text))) return;
            const origHtml = btn.innerHTML;
            const origClass = btn.className;
            const resolvedLabel = copiedLabel || t('clipboard.copied', 'Copied');
            btn.className = `${origClass.replace(/fc-btn-(primary|ghost)/g, '').trim()} bg-[#047857] text-white border border-emerald-glow/40`.trim();
            btn.innerHTML = `<i class="fas fa-check mr-1" aria-hidden="true"></i> ${escapeHtml(resolvedLabel)}`;
            setTimeout(() => {
                btn.className = origClass;
                btn.innerHTML = origHtml;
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

    const staticQrTextarea = document.getElementById('payg_qris_static_payload');
    const qrPreviewFrame = document.getElementById('qris-preview-frame');
    const qrisDropzone = document.getElementById('qris-dropzone');
    const qrisImageInput = document.getElementById('qris-image-input');
    const qrisDecodeStatus = document.getElementById('qris-decode-status');
    const badgeStaticQrState = document.getElementById('badge-static-qr-state');
    const previewCrcBadge = document.getElementById('preview-crc-badge');
    const previewMerchantName = document.getElementById('preview-merchant-name');
    const previewMerchantCity = document.getElementById('preview-merchant-city');
    const previewAcquirerNmid = document.getElementById('preview-acquirer-nmid');

    const authDialog = document.getElementById('payg-secret-auth-dialog');
    const authForm = document.getElementById('payg-secret-auth-form');
    const authPassword = document.getElementById('payg-secret-password');
    const authError = document.getElementById('payg-secret-auth-error');
    const authSubmit = document.getElementById('submit-payg-secret-auth');
    const getQris = () => window.FastCargoQris || qrisModule;
    const jsonHeaders = { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken };
    const savedMask = paygSecretInput?.value || '';
    const revealed = document.createElement('output');
    revealed.className = 'hidden block break-all rounded-lg bg-surface-0 p-2 font-mono text-xs';
    paygSecretInput?.parentElement?.after(revealed);

    let cachedRevealedSecret = '';
    let remaskTimer;
    let pendingReveal;
    let finishReveal;
    const clearRevealed = () => {
        clearTimeout(remaskTimer);
        cachedRevealedSecret = '';
        revealed.textContent = '';
        revealed.classList.add('hidden');
        if (paygSecretInput) paygSecretInput.type = 'password';
        if (iconToggleSecret) iconToggleSecret.className = 'fas fa-eye';
    };

    function resolveActivePaygSecret() {
        const draft = paygSecretInput?.value.trim();
        if (draft && draft !== savedMask) return Promise.resolve(draft);
        if (cachedRevealedSecret) return Promise.resolve(cachedRevealedSecret);
        if (!authDialog || !authForm) return Promise.resolve('');
        if (!pendingReveal) {
            authError?.classList.add('hidden');
            authForm.reset();
            authDialog.showModal();
            authPassword?.focus();
            pendingReveal = new Promise((resolve) => { finishReveal = resolve; });
        }
        return pendingReveal;
    }

    document.getElementById('cancel-payg-secret-auth')?.addEventListener('click', () => authDialog?.close());
    authDialog?.addEventListener('close', () => {
        finishReveal?.('');
        finishReveal = null;
        pendingReveal = null;
        authForm?.reset();
    });

    authForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (authSubmit.disabled) return;
        authSubmit.disabled = true;
        authError.classList.add('hidden');
        const currentReveal = pendingReveal;
        try {
            const response = await fetch(revealSecretUrl, {
                method: 'POST',
                headers: jsonHeaders,
                body: JSON.stringify({ password: authPassword.value }),
                cache: 'no-store',
            });
            const data = await response.json();
            if (pendingReveal !== currentReveal || !authDialog.open) return;
            if (!response.ok || !data.secret) {
                throw new Error(data.errors?.password?.[0] || data.message || t('settings.payment.secret_load_failed', 'Could not load the payment gateway secret.'));
            }
            cachedRevealedSecret = data.secret;
            clearTimeout(remaskTimer);
            remaskTimer = setTimeout(clearRevealed, 30000);
            finishReveal(cachedRevealedSecret);
            finishReveal = null;
            authDialog.close();
        } catch (error) {
            if (pendingReveal === currentReveal && authDialog.open) {
                authError.textContent = error.message;
                authError.classList.remove('hidden');
                authPassword.focus();
            }
        } finally {
            authPassword.value = '';
            authSubmit.disabled = false;
        }
    });

    if (btnToggleSecret && paygSecretInput && iconToggleSecret && btnToggleSecret.dataset.fcBound !== '1') {
        btnToggleSecret.dataset.fcBound = '1';
        btnToggleSecret.addEventListener('click', async () => {
            if (paygSecretInput.type === 'text' || !revealed.classList.contains('hidden')) {
                clearRevealed();
                return;
            }
            if (paygSecretInput.value.trim() && paygSecretInput.value !== savedMask) {
                paygSecretInput.type = 'text';
                remaskTimer = setTimeout(clearRevealed, 30000);
            } else {
                const secret = await resolveActivePaygSecret();
                if (!secret) return;
                revealed.textContent = secret;
                revealed.classList.remove('hidden');
            }
            iconToggleSecret.className = 'fas fa-eye-slash';
        });
    }
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) clearRevealed();
    });

    if (paygSecretInput) bindCopyButton(btnCopySecret, resolveActivePaygSecret);
    if (paygWebhookInput) bindCopyButton(btnCopyWebhook, () => paygWebhookInput.value, t('settings.payment.copied_excl', 'Copied!'));

    function setDecodeBanner(variant, htmlMessage) {
        if (!qrisDecodeStatus) return;
        qrisDecodeStatus.className = `alert rounded-xl border px-3 py-2 mt-2 text-[11px] leading-relaxed ${ALERT_TONES[variant] || ALERT_TONES.info}`;
        qrisDecodeStatus.innerHTML = htmlMessage;
    }

    function renderEmptyQrPreview(message) {
        if (!qrPreviewFrame) return;
        const msg = escapeHtml(message || t('settings.payment.empty_qris_hint', 'Upload your merchant QRIS poster or paste an EMVCo QRIS string.'));
        qrPreviewFrame.innerHTML =
            '<div class="text-center text-slate-700 py-3 px-2">' +
            '<i class="fas fa-qrcode fa-2x mb-2 text-slate-500" aria-hidden="true"></i>' +
            `<div class="text-xs font-semibold text-slate-800">${escapeHtml(t('settings.payment.no_static_qris', 'No Static QRIS Configured'))}</div>` +
            `<div class="text-[11px] text-slate-600 mt-0.5">${msg}</div></div>`;
    }

    function updateMerchantMetadataUi(rawValue) {
        const qris = getQris();
        const cleaned = qris.cleanQrisString(rawValue);
        if (!cleaned) {
            if (previewMerchantName) previewMerchantName.textContent = '-';
            if (previewMerchantCity) previewMerchantCity.textContent = '-';
            if (previewAcquirerNmid) previewAcquirerNmid.textContent = '-';
            if (previewCrcBadge) {
                previewCrcBadge.className = 'fc-badge fc-badge-slate';
                previewCrcBadge.textContent = t('settings.payment.crc_unconfigured', 'CRC-16 Unconfigured');
            }
            if (badgeStaticQrState) {
                badgeStaticQrState.className = 'fc-badge fc-badge-slate';
                badgeStaticQrState.textContent = t('settings.payment.not_set', 'Not Set');
            }
            return null;
        }

        const parsed = qris.parseEmvcoQris(cleaned);
        if (previewMerchantName) previewMerchantName.textContent = parsed.merchantName || '-';
        if (previewMerchantCity) previewMerchantCity.textContent = parsed.merchantCity || '-';
        if (previewAcquirerNmid) {
            const acq = parsed.acquirerLabel || parsed.acquirerDomain || '';
            const nmid = parsed.nmid || '';
            previewAcquirerNmid.textContent = acq && nmid ? `${acq} · ${nmid}` : (acq || nmid || '-');
        }
        if (previewCrcBadge) {
            previewCrcBadge.className = `fc-badge ${parsed.crcValid && parsed.valid ? 'fc-badge-emerald' : 'fc-badge-crimson'}`;
            previewCrcBadge.innerHTML = parsed.crcValid && parsed.valid
                ? `<i class="fas fa-check-circle" aria-hidden="true"></i> ${escapeHtml(t('settings.payment.crc_valid', 'CRC-16 Valid'))}`
                : `<i class="fas fa-exclamation-triangle" aria-hidden="true"></i> ${escapeHtml(t('settings.payment.crc_invalid', 'CRC-16 Invalid'))}`;
        }
        if (badgeStaticQrState) {
            badgeStaticQrState.className = parsed.valid ? 'fc-badge fc-badge-emerald' : 'fc-badge fc-badge-crimson';
            badgeStaticQrState.textContent = parsed.valid
                ? t('settings.payment.ready_to_save', 'Ready to Save')
                : t('settings.payment.invalid', 'Invalid');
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
            else renderEmptyQrPreview(data.metadata?.error || t('settings.payment.invalid_qris_format', 'Invalid EMVCo QRIS format or CRC-16 checksum.'));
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
                setDecodeBanner('warning', `<i class="fas fa-exclamation-triangle mr-1" aria-hidden="true"></i> ${escapeHtml(parsed.error || t('settings.payment.invalid_qris_string', 'Invalid EMVCo QRIS string.'))}`);
            } else if (parsed?.valid && qrisDecodeStatus && !qrisDecodeStatus.classList.contains('d-none')) {
                const merchantName = escapeHtml(parsed.merchantName || t('settings.payment.merchant', 'Merchant'));
                const saveAction = `<strong>${escapeHtml(t('settings.payment.save_action', 'Save Payment Settings'))}</strong>`;
                const msg = escapeHtml(t('settings.payment.valid_qris_detected', 'Valid EMVCo QRIS detected (:merchant). Click :action to apply.'))
                    .replaceAll(':merchant', merchantName)
                    .replaceAll(':action', saveAction);
                setDecodeBanner('success', `<i class="fas fa-check-circle mr-1" aria-hidden="true"></i> ${msg}`);
            }
        });
    }

    async function handleQrImageFile(file) {
        if (!file) return;
        const isImage = (file.type && file.type.startsWith('image/')) || /\.(png|jpe?g|webp|gif|bmp)$/i.test(file.name || '');
        if (!isImage) {
            setDecodeBanner('warning', `<i class="fas fa-exclamation-triangle mr-1" aria-hidden="true"></i> ${escapeHtml(t('settings.payment.invalid_image_file', 'Please select a valid image file (PNG, JPG, or WEBP).'))}`);
            return;
        }
        setDecodeBanner('info', `<i class="fas fa-circle-notch fa-spin mr-1" aria-hidden="true"></i> ${escapeHtml(t('settings.payment.decoding_qr', 'Decoding QR image directly in your browser...'))}`);
        try {
            const decoded = await getQris().decodeQrFromFile(file);
            if (staticQrTextarea) staticQrTextarea.value = decoded.rawText;
            const parsed = updateMerchantMetadataUi(decoded.rawText);
            await refreshServerQrSvgPreview(decoded.rawText);
            if (parsed?.valid) {
                const acq = parsed.acquirerLabel ? ` (${escapeHtml(parsed.acquirerLabel)})` : '';
                const saveAction = `<strong>${escapeHtml(t('settings.payment.save_action', 'Save Payment Settings'))}</strong>`;
                const msg = escapeHtml(t('settings.payment.decoded_success', 'Decoded via :method:acquirer. Review merchant identity & click :action.'))
                    .replaceAll(':method', `<strong>${escapeHtml(decoded.method)}</strong>`)
                    .replaceAll(':acquirer', acq)
                    .replaceAll(':action', saveAction);
                setDecodeBanner('success', `<i class="fas fa-check-circle mr-1" aria-hidden="true"></i> ${msg}`);
            } else {
                const errMsg = escapeHtml(parsed?.error || t('settings.payment.not_emvco_qris', 'Not an EMVCo QRIS code.'));
                const msg = escapeHtml(t('settings.payment.decoded_invalid', 'QR read via :method, but EMVCo QRIS validation failed: :error'))
                    .replaceAll(':method', `<strong>${escapeHtml(decoded.method)}</strong>`)
                    .replaceAll(':error', errMsg);
                setDecodeBanner('warning', `<i class="fas fa-exclamation-triangle mr-1" aria-hidden="true"></i> ${msg}`);
            }
        } catch (err) {
            setDecodeBanner('danger', `<i class="fas fa-times-circle mr-1" aria-hidden="true"></i> ${escapeHtml(err.message || t('settings.payment.decode_failed', 'Unable to decode QR code from image.'))}`);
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

    const webhookUrlInput = document.getElementById('webhook-guide-url');
    const webhookParamsEl = document.getElementById('webhook-guide-params-template');
    if (webhookUrlInput) bindCopyButton(document.getElementById('btn-copy-webhook-guide-url'), () => webhookUrlInput.value);
    bindCopyButton(document.getElementById('btn-copy-webhook-guide-secret'), resolveActivePaygSecret);
    if (webhookParamsEl) bindCopyButton(document.getElementById('btn-copy-webhook-guide-params'), () => webhookParamsEl.textContent.trim());

    const dryrunText = document.getElementById('webhook-guide-dryrun-text');
    const btnDryrun = document.getElementById('btn-run-webhook-guide-dryrun');
    const dryrunResult = document.getElementById('webhook-guide-dryrun-result');
    if (btnDryrun && dryrunText && dryrunResult && btnDryrun.dataset.fcBound !== '1') {
        btnDryrun.dataset.fcBound = '1';
        btnDryrun.addEventListener('click', async () => {
            const text = dryrunText.value.trim();
            if (!text) return;
            btnDryrun.disabled = true;
            dryrunResult.className = `alert rounded-xl border px-3.5 py-2.5 text-xs mt-2 ${ALERT_TONES.info}`;
            dryrunResult.innerHTML = `<i class="fas fa-circle-notch fa-spin mr-1.5" aria-hidden="true"></i> ${escapeHtml(t('settings.payment.verifying_extraction', 'Verifying amount extraction...'))}`;
            try {
                const resp = await fetch(webhookTestUrl, {
                    method: 'POST',
                    headers: jsonHeaders,
                    body: JSON.stringify({ notification_text: text }),
                });
                const data = await resp.json();
                if (resp.ok && data.success) {
                    const variant = data.matching_invoices > 0 ? 'success' : 'info';
                    const matchText = t('settings.payment.pending_match', ':count pending match', { count: Number(data.matching_invoices) });
                    const matchBadge = data.matching_invoices > 0 ? ` <span class="fc-badge fc-badge-emerald ml-1">${escapeHtml(matchText)}</span>` : '';
                    const amountHtml = `<strong class="font-mono">IDR ${Number(data.amount).toLocaleString('id-ID')}</strong>`;
                    const extractedMsg = escapeHtml(t('settings.payment.amount_extracted', ':amount extracted - :message'))
                        .replaceAll(':amount', amountHtml)
                        .replaceAll(':message', escapeHtml(data.message || ''));
                    dryrunResult.className = `alert rounded-xl border px-3.5 py-2.5 text-xs mt-2 ${ALERT_TONES[variant]}`;
                    dryrunResult.innerHTML = `${extractedMsg}${matchBadge}`;
                } else {
                    dryrunResult.className = `alert rounded-xl border px-3.5 py-2.5 text-xs mt-2 ${ALERT_TONES.warning}`;
                    dryrunResult.textContent = data.message || t('settings.payment.extraction_failed', 'Could not extract a positive IDR amount.');
                }
            } catch (err) {
                dryrunResult.className = `alert rounded-xl border px-3.5 py-2.5 text-xs mt-2 ${ALERT_TONES.danger}`;
                dryrunResult.textContent = t('settings.payment.webhook_preview_failed', 'Webhook preview failed: :reason', { reason: err.message });
            } finally {
                btnDryrun.disabled = false;
            }
        });
    }
}
