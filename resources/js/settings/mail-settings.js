import { escapeHtml } from './settings-helpers.js';
import { t } from '../ui/i18n.js';

export function initMailSettings(ctx = {}) {
    const mailMailerSelect = document.getElementById('mail_mailer');
    const smtpServerGroup = document.getElementById('smtpServerGroup');
    const smtpCredentialsRow = document.getElementById('smtpCredentialsRow');
    const badgeMailDriver = document.getElementById('badge-mail-driver');
    const badgeMailStatus = document.getElementById('badge-mail-status');
    const presetBtn = document.getElementById('btn-apply-mail-defaults');
    const resendFields = document.getElementById('mail-resend-fields');

    const initialSmtpClass = badgeMailStatus?.dataset.smtpClass || badgeMailStatus?.className || 'fc-badge fc-badge-crimson';
    const initialSmtpHtml = badgeMailStatus?.dataset.smtpHtml || badgeMailStatus?.innerHTML || '';

    function toggleMailDriverFields() {
        if (!mailMailerSelect) return;
        const isLog = mailMailerSelect.value === 'log';
        const isSmtp = mailMailerSelect.value === 'smtp';
        smtpServerGroup?.classList.toggle('d-none', !isSmtp);
        smtpCredentialsRow?.classList.toggle('d-none', !isSmtp);
        presetBtn?.classList.toggle('d-none', !isSmtp);
        const isResend = mailMailerSelect.value === 'resend';
        resendFields?.classList.toggle('d-none', !isResend);
        if (resendFields) resendFields.disabled = !isResend;

        if (badgeMailDriver) {
            badgeMailDriver.textContent = t('settings.mail.driver', 'Driver: :driver', { driver: mailMailerSelect.value.toUpperCase() });
        }
        if (badgeMailStatus) {
            if (isLog) {
                badgeMailStatus.className = 'fc-badge fc-badge-cyan';
                badgeMailStatus.innerHTML = `<i class="fas fa-file-alt" aria-hidden="true"></i> ${escapeHtml(t('settings.mail.log_active', 'System Log Active'))}`;
            } else if (isResend) {
                badgeMailStatus.className = 'fc-badge fc-badge-slate';
                badgeMailStatus.textContent = mailMailerSelect.dataset.resendStatus;
            } else {
                badgeMailStatus.className = initialSmtpClass;
                badgeMailStatus.innerHTML = initialSmtpHtml;
            }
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
                ['mail_host', presetBtn.dataset.host ?? preset.host ?? ''],
                ['mail_port', presetBtn.dataset.port ?? preset.port ?? '587'],
                ['mail_encryption', presetBtn.dataset.encryption ?? preset.encryption ?? 'tls'],
                ['mail_username', presetBtn.dataset.username ?? preset.username ?? ''],
                ['mail_from_address', presetBtn.dataset.fromAddress ?? preset.fromAddress ?? preset.from_address ?? ''],
                ['mail_from_name', presetBtn.dataset.fromName ?? preset.fromName ?? preset.from_name ?? 'FastCargo'],
            ];

            fields.forEach(([id, value]) => {
                const input = document.getElementById(id);
                if (!input) return;
                if (value !== undefined && value !== null && String(value) !== '') {
                    input.value = String(value);
                }
            });

            document.getElementById('mail_password')?.focus();
        });
    }
}
