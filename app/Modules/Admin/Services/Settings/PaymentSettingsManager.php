<?php

namespace App\Modules\Admin\Services\Settings;

use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Services\PayG\PaymentWebhookMatcher;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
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
        $rawStaticQr = AdmSystemSetting::get('payg_qris_static_payload')
            ?? AdmSystemSetting::get('payg_sgpay_static_qr', '');
        $paygStaticQr = PayGPaymentGatewayService::cleanQrisString((string) $rawStaticQr);
        $paygSecret = (string) AdmSystemSetting::get('payg_secret', config('payg.secret', ''));
        $merchantPreview = $paygStaticQr !== '' ? $this->paygService->parseEmvcoMetadata($paygStaticQr) : null;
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
                'is_secret_configured' => $paygSecret !== '',
                'webhook_url' => url('/api/internal/payg/webhook'),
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
            if ($cleanedQr !== '' && ! $this->paygService->isValidEmvcoQris($cleanedQr)) {
                $meta = $this->paygService->parseEmvcoMetadata($cleanedQr);
                $reason = $meta['error'] ?? 'Invalid EMVCo ASPI QRIS format or CRC-16 checksum.';

                throw ValidationException::withMessages([
                    $fieldKey => "Invalid static QRIS: {$reason}",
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
                    'message' => 'No positive IDR amount was found in the notification text.',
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
                    ? 'Amount detected and uniquely matches 1 pending invoice.'
                    : ($matchingInvoices > 1
                        ? "Warning: {$matchingInvoices} pending invoices share this amount (409 Conflict)."
                        : 'Amount extracted; no pending invoice with this amount in the last 24 hours.'),
            ],
        ];
    }
}
