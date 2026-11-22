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
            '<span class="badge bg-danger px-2 py-1 small"><i class="fas fa-plug me-1"></i> Offline</span>';
        if (wagDetailStatus) {
            wagDetailStatus.className = 'fw-bold small text-danger';
            wagDetailStatus.innerHTML = '<i class="fas fa-times-circle me-1"></i> Offline / Disconnected';
        }
        if (wagDetailPhone) {
            wagDetailPhone.innerHTML = '<span class="text-muted fst-italic">Not Connected</span>';
        }
        if (wagDetailPairedAt) {
            wagDetailPairedAt.innerHTML = '<i class="far fa-clock me-1"></i> Awaiting scan';
        }
        wagLeftBox.innerHTML =
            '<div class="text-danger mb-2"><i class="fas fa-plug fa-3x"></i></div>' +
            '<span class="badge bg-danger px-2 py-1 mb-1 small">waG Offline</span>' +
            '<div class="text-muted" style="font-size: 10px;">Service unreachable</div>';
    }

    function renderConnected(data) {
        wagBadgeEl.innerHTML =
            '<span class="badge bg-success px-2 py-1 small"><i class="fas fa-check-circle me-1"></i> Connected</span>';
        const rawPhone = data.user?.phone ? String(data.user.phone) : '';
        const userPhone = rawPhone ? `+${rawPhone}` : '';
        const userName = data.user?.name || (rawPhone ? `WhatsApp (${userPhone})` : 'Device Connected');

        if (wagDetailStatus) {
            wagDetailStatus.className = 'fw-bold small text-success';
            wagDetailStatus.innerHTML = '<i class="fas fa-check-circle me-1"></i> Online';
        }
        if (wagDetailPhone) {
            wagDetailPhone.innerHTML = userPhone
                ? `<code>${escapeHtml(userPhone)}</code>`
                : '<span class="text-muted fst-italic">Connected</span>';
        }
        if (wagDetailPairedAt && data.paired_at) {
            wagDetailPairedAt.innerHTML = `<i class="far fa-clock me-1"></i> ${escapeHtml(data.paired_at)}`;
        }
        wagLeftBox.innerHTML =
            '<div class="text-success mb-2"><i class="fab fa-whatsapp fa-3x"></i></div>' +
            '<span class="badge bg-success px-2 py-1 mb-1 small"><i class="fas fa-check-circle me-1"></i> Session Connected</span>' +
            `<div class="small fw-bold text-dark mb-0" style="font-size: 11px;">${escapeHtml(userName)}</div>` +
            `<code class="text-muted" style="font-size: 10px;">${escapeHtml(userPhone)}</code>`;
    }

    function renderPairingQr(data) {
        wagBadgeEl.innerHTML =
            '<span class="badge bg-warning text-dark px-2 py-1 small"><i class="fas fa-qrcode me-1"></i> Pairing Needed</span>';
        if (wagDetailStatus) {
            wagDetailStatus.className = 'fw-bold small text-warning';
            wagDetailStatus.innerHTML = '<i class="fas fa-hourglass-half me-1"></i> Awaiting Pairing';
        }
        if (wagDetailPhone) {
            wagDetailPhone.innerHTML = '<span class="text-muted fst-italic">Not Connected</span>';
        }
        if (wagDetailPairedAt) {
            wagDetailPairedAt.innerHTML = '<i class="far fa-clock me-1"></i> Awaiting scan';
        }
        wagLeftBox.innerHTML =
            `<div class="p-1 bg-white rounded border mb-1 d-flex align-items-center justify-content-center" style="width: 122px; height: 122px;">${data.qr_svg}</div>` +
            '<div class="fw-bold text-dark" style="font-size: 11px;"><i class="fas fa-qrcode me-1 text-primary"></i> Scan WhatsApp QR</div>' +
            '<div class="text-muted" style="font-size: 9.5px;">Open WhatsApp &gt; Linked Devices</div>';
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
