import { t } from '../ui/i18n.js';

let wagPollTimer = null;

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

export function initWhatsappSettings(ctx = {}) {
    const wagStatusUrl = ctx.wagStatusUrl || '/wa-gateway/status';
    const wagBadgeEl = document.getElementById('wag-status-badge');
    const wagLeftBox = document.getElementById('wag-left-box');
    const wagDetailStatus = document.getElementById('wag-detail-status');
    const wagDetailPhone = document.getElementById('wag-detail-phone');
    const lastSeen = document.getElementById('wag-last-seen');

    if (wagPollTimer) {
        clearInterval(wagPollTimer);
        wagPollTimer = null;
    }

    if (!wagBadgeEl || !wagLeftBox) {
        return;
    }

    function renderOffline() {
        wagBadgeEl.innerHTML =
            `<span class="fc-badge fc-badge-crimson"><i class="fas fa-plug" aria-hidden="true"></i> ${escapeHtml(t('settings.whatsapp.offline', 'Offline'))}</span>`;
        if (wagDetailStatus) {
            wagDetailStatus.className = 'text-xs font-semibold text-[#FDA4AF]';
            wagDetailStatus.innerHTML = `<i class="fas fa-times-circle mr-1" aria-hidden="true"></i> ${escapeHtml(t('settings.whatsapp.offline_disconnected', 'Offline / Disconnected'))}`;
        }
        if (wagDetailPhone) {
            wagDetailPhone.innerHTML = `<span class="text-ink-muted italic">${escapeHtml(t('settings.whatsapp.not_connected', 'Not Connected'))}</span>`;
        }
        wagLeftBox.innerHTML =
            '<div class="text-[#FDA4AF] mb-2"><i class="fas fa-plug fa-2x" aria-hidden="true"></i></div>' +
            `<span class="fc-badge fc-badge-crimson mb-1.5">${escapeHtml(t('settings.whatsapp.wag_offline', 'waG Offline'))}</span>` +
            `<div class="text-[11px] text-ink-muted">${escapeHtml(t('settings.whatsapp.service_unreachable', 'Service unreachable'))}</div>`;
    }

    function renderConnected(data) {
        wagBadgeEl.innerHTML =
            `<span class="fc-badge fc-badge-emerald"><i class="fas fa-check-circle" aria-hidden="true"></i> ${escapeHtml(t('settings.whatsapp.connected', 'Connected'))}</span>`;
        const rawPhone = data.user?.phone ? String(data.user.phone) : '';
        const userPhone = rawPhone ? `+${rawPhone}` : '';
        const userName = data.user?.name || (rawPhone ? `WhatsApp (${userPhone})` : t('settings.whatsapp.device_connected', 'Device Connected'));

        if (wagDetailStatus) {
            wagDetailStatus.className = 'text-xs font-semibold text-[#6EE7B7]';
            wagDetailStatus.innerHTML = `<i class="fas fa-check-circle mr-1" aria-hidden="true"></i> ${escapeHtml(t('settings.whatsapp.online', 'Online'))}`;
        }
        if (wagDetailPhone) {
            wagDetailPhone.innerHTML = userPhone
                ? `<code class="font-mono text-xs text-ink-primary">${escapeHtml(userPhone)}</code>`
                : `<span class="text-ink-muted italic">${escapeHtml(t('settings.whatsapp.connected', 'Connected'))}</span>`;
        }
        wagLeftBox.innerHTML =
            '<div class="text-[#6EE7B7] mb-2"><i class="fab fa-whatsapp fa-2x" aria-hidden="true"></i></div>' +
            `<span class="fc-badge fc-badge-emerald mb-1.5"><i class="fas fa-check-circle" aria-hidden="true"></i> ${escapeHtml(t('settings.whatsapp.session_connected', 'Session Connected'))}</span>` +
            `<div class="text-xs font-semibold text-ink-primary">${escapeHtml(userName)}</div>` +
            `<code class="font-mono text-[11px] text-ink-secondary mt-0.5">${escapeHtml(userPhone)}</code>`;
    }

    function renderPairingQr(data) {
        wagBadgeEl.innerHTML =
            `<span class="fc-badge fc-badge-amber"><i class="fas fa-qrcode" aria-hidden="true"></i> ${escapeHtml(t('settings.whatsapp.pairing_needed', 'Pairing Needed'))}</span>`;
        if (wagDetailStatus) {
            wagDetailStatus.className = 'text-xs font-semibold text-[#FCD34D]';
            wagDetailStatus.innerHTML = `<i class="fas fa-hourglass-half mr-1" aria-hidden="true"></i> ${escapeHtml(t('settings.whatsapp.awaiting_pairing', 'Awaiting Pairing'))}`;
        }
        if (wagDetailPhone) {
            wagDetailPhone.innerHTML = `<span class="text-ink-muted italic">${escapeHtml(t('settings.whatsapp.not_connected', 'Not Connected'))}</span>`;
        }
        wagLeftBox.innerHTML = data.qr_svg
            ? `<div class="p-2 bg-white rounded-xl border border-border-strong mb-2 inline-flex items-center justify-center w-[132px] h-[132px] [&_svg]:w-full [&_svg]:h-full">${data.qr_svg}</div>`
                + `<div class="text-xs font-semibold text-ink-primary">${escapeHtml(t('settings.whatsapp.scan_qr', 'Scan WhatsApp QR'))}</div>`
                + `<div class="text-[11px] text-ink-muted mt-0.5">${escapeHtml(t('settings.whatsapp.open_linked_devices', 'Open WhatsApp > Linked Devices'))}</div>`
            : `<p class="text-sm text-ink-secondary">${escapeHtml(t('settings.whatsapp.waiting_for_qr', 'Waiting for a pairing code.'))}</p>`;
    }

    function checkWagStatus() {
        fetch(wagStatusUrl, { headers: { Accept: 'application/json' } })
            .then((res) => res.json())
            .then((data) => {
                if (lastSeen && data.last_seen) lastSeen.textContent = data.last_seen;
                if (!data.reachable) renderOffline();
                else if (data.connected) renderConnected(data);
                else renderPairingQr(data);
            })
            .catch(renderOffline);
    }

    const panel = document.querySelector('[data-settings-panel="whatsapp"]');
    const syncPolling = () => {
        const active = !document.hidden && panel && !panel.classList.contains('hidden');
        if (active && !wagPollTimer) {
            checkWagStatus();
            wagPollTimer = setInterval(checkWagStatus, 4000);
        } else if (!active && wagPollTimer) {
            clearInterval(wagPollTimer);
            wagPollTimer = null;
        }
    };
    document.addEventListener('visibilitychange', syncPolling);
    window.addEventListener('fastcargo:settings-tab-changed', syncPolling);
    syncPolling();
}
