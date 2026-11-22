export function initMailSettings(ctx = {}) {
    const mailMailerSelect = document.getElementById('mail_mailer');
    const smtpServerGroup = document.getElementById('smtpServerGroup');
    const smtpCredentialsRow = document.getElementById('smtpCredentialsRow');
    const badgeMailDriver = document.getElementById('badge-mail-driver');
    const badgeMailStatus = document.getElementById('badge-mail-status');
    const presetBtn = document.getElementById('btn-preset-resend');

    function toggleMailDriverFields() {
        if (!mailMailerSelect) return;
        const isLog = mailMailerSelect.value === 'log';
        smtpServerGroup?.classList.toggle('d-none', isLog);
        smtpCredentialsRow?.classList.toggle('d-none', isLog);
        presetBtn?.classList.toggle('d-none', isLog);

        if (badgeMailDriver) {
            badgeMailDriver.textContent = `Driver: ${isLog ? 'LOG' : 'SMTP'}`;
        }
        if (badgeMailStatus && isLog) {
            badgeMailStatus.className = 'badge bg-info text-dark';
            badgeMailStatus.innerHTML = '<i class="fas fa-file-alt me-1"></i> Local Log Active';
        }
    }

    if (mailMailerSelect && mailMailerSelect.dataset.fcBound !== '1') {
        mailMailerSelect.dataset.fcBound = '1';
        mailMailerSelect.addEventListener('change', toggleMailDriverFields);
        toggleMailDriverFields();
    }

    if (presetBtn && presetBtn.dataset.fcBound !== '1') {
        presetBtn.dataset.fcBound = '1';
        presetBtn.addEventListener('click', () => {
            if (mailMailerSelect) {
                mailMailerSelect.value = 'smtp';
                toggleMailDriverFields();
            }

            const preset = ctx.mailPreset || {};
            const fields = [
                ['mail_host', presetBtn.dataset.host ?? preset.host],
                ['mail_port', presetBtn.dataset.port ?? preset.port ?? '465'],
                ['mail_encryption', presetBtn.dataset.encryption ?? preset.encryption ?? 'ssl'],
                ['mail_username', presetBtn.dataset.username ?? preset.username],
                ['mail_from_address', presetBtn.dataset.fromAddress ?? preset.fromAddress ?? preset.from_address],
                ['mail_from_name', presetBtn.dataset.fromName ?? preset.fromName ?? preset.from_name ?? 'FastCargo'],
            ];

            fields.forEach(([id, value]) => {
                const input = document.getElementById(id);
                if (!input) return;
                const resolved = value !== undefined && value !== null && String(value) !== ''
                    ? String(value)
                    : (input.getAttribute('placeholder') || '');
                if (resolved) {
                    input.value = resolved;
                }
            });

            document.getElementById('mail_password')?.focus();
        });
    }
}
