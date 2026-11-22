import { initMailSettings } from './mail-settings.js';
import { initLlmSettings, focusTestButton } from './llm-settings.js';
import { initWhatsappSettings } from './whatsapp-settings.js';
import { initPaymentSettings } from './payment-settings.js';

function resolveSettingsContext() {
    const cfg = (typeof window !== 'undefined' && window.FastCargoAdminSettingsConfig) || {};
    const csrfMeta = typeof document !== 'undefined'
        ? document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        : '';

    return {
        csrfToken: csrfMeta || cfg.csrfToken || '',
        updateUrl: cfg.updateUrl || '/settings',
        aiTestUrl: cfg.aiTestUrl || '/settings/ai/test',
        aiModelsAddUrl: cfg.aiModelsAddUrl || '/settings/ai/models',
        aiModelsDeleteUrl: cfg.aiModelsDeleteUrl || '/settings/ai/models',
        wagStatusUrl: cfg.wagStatusUrl || '/wa-gateway/status',
        qrPreviewUrl: cfg.qrPreviewUrl || '/settings/payment/qr-preview',
        revealSecretUrl: cfg.revealSecretUrl || '/settings/payment/reveal-secret',
        webhookTestUrl: cfg.webhookTestUrl || '/settings/payment/webhook-test',
        mailPreset: cfg.mailPreset || {},
    };
}

export function initAdminSettings() {
    const hasSettingsDom = Boolean(
        document.getElementById('mail_mailer') ||
        document.getElementById('formAiSettings') ||
        document.getElementById('wag-status-badge') ||
        document.getElementById('formPaygSettings')
    );

    if (!hasSettingsDom) {
        return;
    }

    const ctx = resolveSettingsContext();
    initMailSettings(ctx);
    initLlmSettings(ctx);
    initWhatsappSettings(ctx);
    initPaymentSettings(ctx);
}

export { focusTestButton };

if (typeof window !== 'undefined') {
    window.focusTestButton = focusTestButton;
    window.FastCargoAdminSettings = {
        init: initAdminSettings,
        focusTestButton,
    };
}
