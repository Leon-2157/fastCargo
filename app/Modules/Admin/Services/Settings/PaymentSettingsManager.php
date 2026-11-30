<?php

namespace App\Modules\Admin\Services\Settings;

use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Services\EmvcoQrisService;
use App\Modules\Shared\Services\PayG\PaymentWebhookMatcher;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use App\Modules\Shared\Services\SettingsMode;
use Illuminate\Validation\ValidationException;

class PaymentSettingsManager
{
    public function __construct(
        private readonly PayGPaymentGatewayService $paygService,
        private readonly PaymentWebhookMatcher $webhookMatcher,
    ) {}

    /**
     * @return array{paygConfig: array<string, mixed>, merchantPreview: ?array<string, mixed>, staticQrSvg: ?string}
     */
    public function buildConfig(): array
    {
        $paygStatus = $this->paygService->getGatewayStatus();
        $paygActiveMode = AdmSystemSetting::get('payg_active_mode', 'direct_qris');
        $rawStaticQr = PayGPaymentGatewayService::configuredMerchantQr();
        $paygStaticQr = PayGPaymentGatewayService::cleanQrisString((string) $rawStaticQr);
        $paygSecret = PayGPaymentGatewayService::configuredSharedSecret();
        $metadata = $this->paygService->parseEmvcoMetadata($paygStaticQr);
        $isMerchantConfigured = app(EmvcoQrisService::class)->isPilotMerchantQr($metadata);
        if (SettingsMode::locked()) {
            $paygStaticQr = '';
        }
        $merchantPreview = $paygStaticQr !== '' ? $metadata : null;
        $staticQrSvg = ($paygStaticQr !== '' && ($merchantPreview['valid'] ?? false))
            ? $this->paygService->renderQrSvg($paygStaticQr)
            : null;

        return [
            'paygConfig' => [
                'status' => $paygStatus,
                'active_mode' => (string) $paygActiveMode,
                'qris_static_payload' => $paygStaticQr,
                'sgpay_static_qr' => $paygStaticQr,
                'merchant_preview' => $merchantPreview,
                'static_qr_svg' => $staticQrSvg,
                'secret' => $paygSecret !== '' ? '••••••••••••••••' : '',
                'is_merchant_configured' => $isMerchantConfigured,
                'is_secret_configured' => $paygSecret !== '',
                'webhook_url' => rtrim(config('app.portal_urls.landing'), '/').'/api/internal/payg/webhook',
            ],
            'merchantPreview' => $merchantPreview,
            'staticQrSvg' => $staticQrSvg,
        ];
    }

    /**
     * Validate and normalize static QRIS payload before persistence.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function validateAndNormalizeStaticQr(array $validated): array
    {
        foreach (['payg_qris_static_payload', 'payg_sgpay_static_qr'] as $fieldKey) {
            if (! array_key_exists($fieldKey, $validated)) {
                continue;
            }

            if ($validated[$fieldKey] === null) {
                $validated[$fieldKey] = '';

                continue;
            }

            $cleanedQr = PayGPaymentGatewayService::cleanQrisString((string) $validated[$fieldKey]);
            $meta = $this->paygService->parseEmvcoMetadata($cleanedQr);
            if ($cleanedQr !== '' && ! app(EmvcoQrisService::class)->isPilotMerchantQr($meta)) {
                $reason = $meta['error'] ?? __('A static IDR GoPay merchant QRIS is required.');

                throw ValidationException::withMessages([
                    $fieldKey => __('Invalid static QRIS: :reason', ['reason' => $reason]),
                ]);
            }

            $validated[$fieldKey] = $cleanedQr;
        }

        return $validated;
    }

    /**
     * Sync updated PayG mode, static QRIS, and secret to the PayG daemon.
     *
     * @param  array<string, mixed>  $validated
     */
    public function syncDaemonSettings(array $validated): void
    {
        if (SettingsMode::productionOverrides()) {
            return;
        }

        $daemonConfig = [];
        if (isset($validated['payg_active_mode'])) {
            $daemonConfig['active_mode'] = (string) $validated['payg_active_mode'];
        }

        $staticQr = $validated['payg_qris_static_payload'] ?? $validated['payg_sgpay_static_qr'] ?? null;
        if ($staticQr !== null) {
            $this->paygService->configureStaticQr((string) $staticQr);
            $daemonConfig['qris_static_payload'] = (string) $staticQr;
        }

        if (isset($validated['payg_secret']) && ! empty($validated['payg_secret']) && ! str_starts_with((string) $validated['payg_secret'], '••••')) {
            $daemonConfig['shared_secret'] = (string) $validated['payg_secret'];
        }

        if ($daemonConfig !== []) {
            $this->paygService->updateDaemonConfig($daemonConfig);
        }
    }

    public function revealSecret(): string
    {
        $configured = AdmSystemSetting::get('payg_secret');

        return (is_string($configured) && $configured !== '')
            ? $configured
            : (string) config('payg.secret', '');
    }

    /**
     * @return array<string, mixed>
     */
    public function previewQr(string $rawQr): array
    {
        $cleaned = PayGPaymentGatewayService::cleanQrisString($rawQr);
        if ($cleaned === '') {
            return [
                'success' => true,
                'valid' => false,
                'svg' => null,
                'metadata' => null,
            ];
        }

        $metadata = $this->paygService->parseEmvcoMetadata($cleaned);
        $svg = $metadata['valid'] ? $this->paygService->renderQrSvg($cleaned) : null;

        return [
            'success' => true,
            'valid' => $metadata['valid'],
            'svg' => $svg,
            'metadata' => $metadata,
        ];
    }

    /**
     * Dry-run IDR amount extraction and pending-invoice lookup without mutating state.
     *
     * @return array{status: int, body: array<string, mixed>}
     */
    public function testWebhookExtraction(string $notificationText): array
    {
        $amount = PayGPaymentGatewayService::extractIdrAmount($notificationText);
        if ($amount === null) {
            return [
                'status' => 422,
                'body' => [
                    'success' => false,
                    'amount' => null,
                    'matching_invoices' => 0,
                    'message' => __('No positive IDR amount was found in the notification text.'),
                ],
            ];
        }

        $matchingInvoices = $this->webhookMatcher->countDistinctPendingInvoicesByAmount($amount);

        return [
            'status' => 200,
            'body' => [
                'success' => true,
                'amount' => $amount,
                'formatted_amount' => 'Rp '.number_format($amount, 0, ',', '.'),
                'matching_invoices' => $matchingInvoices,
                'message' => $matchingInvoices === 1
                    ? __('Amount detected and uniquely matches 1 pending invoice.')
                    : ($matchingInvoices > 1
                        ? __('Warning: :count pending invoices share this amount (409 Conflict).', ['count' => $matchingInvoices])
                        : __('Amount extracted; no pending invoice with this amount in the last 24 hours.')),
            ],
        ];
    }
}
