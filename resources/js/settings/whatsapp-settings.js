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
    const wagDetailPairedAt = document.getElementById('wag-detail-paired-at');

    if (wagPollTimer) {
        clearInterval(wagPollTimer);
        wagPollTimer = null;
    }

    if (!wagBadgeEl || !wagLeftBox) {
        return;
    }

    function renderOffline() {
        wagBadgeEl.innerHTML =
            '<span class="fc-badge fc-badge-crimson"><i class="fas fa-plug" aria-hidden="true"></i> Offline</span>';
        if (wagDetailStatus) {
            wagDetailStatus.className = 'text-xs font-semibold text-[#FDA4AF]';
            wagDetailStatus.innerHTML = '<i class="fas fa-times-circle mr-1" aria-hidden="true"></i> Offline / Disconnected';
        }
        if (wagDetailPhone) {
            wagDetailPhone.innerHTML = '<span class="text-ink-muted italic">Not Connected</span>';
        }
        if (wagDetailPairedAt) {
            wagDetailPairedAt.innerHTML = '<i class="far fa-clock mr-1" aria-hidden="true"></i> Awaiting scan';
        }
        wagLeftBox.innerHTML =
            '<div class="text-[#FDA4AF] mb-2"><i class="fas fa-plug fa-2x" aria-hidden="true"></i></div>' +
            '<span class="fc-badge fc-badge-crimson mb-1.5">waG Offline</span>' +
            '<div class="text-[11px] text-ink-muted">Service unreachable</div>';
    }

    function renderConnected(data) {
        wagBadgeEl.innerHTML =
            '<span class="fc-badge fc-badge-emerald"><i class="fas fa-check-circle" aria-hidden="true"></i> Connected</span>';
        const rawPhone = data.user?.phone ? String(data.user.phone) : '';
        const userPhone = rawPhone ? `+${rawPhone}` : '';
        const userName = data.user?.name || (rawPhone ? `WhatsApp (${userPhone})` : 'Device Connected');

        if (wagDetailStatus) {
            wagDetailStatus.className = 'text-xs font-semibold text-[#6EE7B7]';
            wagDetailStatus.innerHTML = '<i class="fas fa-check-circle mr-1" aria-hidden="true"></i> Online';
        }
        if (wagDetailPhone) {
            wagDetailPhone.innerHTML = userPhone
                ? `<code class="font-mono text-xs text-ink-primary">${escapeHtml(userPhone)}</code>`
                : '<span class="text-ink-muted italic">Connected</span>';
        }
        if (wagDetailPairedAt && data.paired_at) {
            wagDetailPairedAt.innerHTML = `<i class="far fa-clock mr-1" aria-hidden="true"></i> ${escapeHtml(data.paired_at)}`;
        }
        wagLeftBox.innerHTML =
            '<div class="text-[#6EE7B7] mb-2"><i class="fab fa-whatsapp fa-2x" aria-hidden="true"></i></div>' +
            '<span class="fc-badge fc-badge-emerald mb-1.5"><i class="fas fa-check-circle" aria-hidden="true"></i> Session Connected</span>' +
            `<div class="text-xs font-semibold text-ink-primary">${escapeHtml(userName)}</div>` +
            `<code class="font-mono text-[11px] text-ink-secondary mt-0.5">${escapeHtml(userPhone)}</code>`;
    }

    function renderPairingQr(data) {
        wagBadgeEl.innerHTML =
            '<span class="fc-badge fc-badge-amber"><i class="fas fa-qrcode" aria-hidden="true"></i> Pairing Needed</span>';
        if (wagDetailStatus) {
            wagDetailStatus.className = 'text-xs font-semibold text-[#FCD34D]';
            wagDetailStatus.innerHTML = '<i class="fas fa-hourglass-half mr-1" aria-hidden="true"></i> Awaiting Pairing';
        }
        if (wagDetailPhone) {
            wagDetailPhone.innerHTML = '<span class="text-ink-muted italic">Not Connected</span>';
        }
        if (wagDetailPairedAt) {
            wagDetailPairedAt.innerHTML = '<i class="far fa-clock mr-1" aria-hidden="true"></i> Awaiting scan';
        }
        wagLeftBox.innerHTML =
            `<div class="p-2 bg-white rounded-xl border border-border-strong mb-2 inline-flex items-center justify-center w-[132px] h-[132px] [&_svg]:w-full [&_svg]:h-full">${data.qr_svg}</div>` +
            '<div class="text-xs font-semibold text-ink-primary"><i class="fas fa-qrcode mr-1 text-cyan-glow" aria-hidden="true"></i> Scan WhatsApp QR</div>' +
            '<div class="text-[11px] text-ink-muted mt-0.5">Open WhatsApp &gt; Linked Devices</div>';
    }

    function checkWagStatus() {
        fetch(wagStatusUrl, { headers: { Accept: 'application/json' } })
            .then((res) => res.json())
            .then((data) => {
                if (!data.reachable) renderOffline();
                else if (data.connected) renderConnected(data);
                else if (data.qr_svg) renderPairingQr(data);
            })
            .catch(() => {});
    }

    wagPollTimer = setInterval(checkWagStatus, 4000);
}
