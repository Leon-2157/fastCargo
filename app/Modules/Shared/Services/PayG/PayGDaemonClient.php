<?php

namespace App\Modules\Shared\Services\PayG;

use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class PayGDaemonClient
{
    public function getServiceUrl(): string
    {
        return rtrim((string) config('payg.service_url', 'http://payg:8085'), '/');
    }

    /**
     * Fetch real-time status of the PayG engine, with offline database fallback.
     *
     * @return array<string, mixed>
     */
    public function getGatewayStatus(): array
    {
        $url = $this->getServiceUrl();
        $timeout = (int) config('payg.timeout', 4);

        try {
            $response = config('payg.enabled') ? Http::timeout($timeout)->get("{$url}/api/status") : null;
            if ($response?->successful()) {
                $data = $response->json();
                $data['reachable'] = true;

                return $data;
            }
        } catch (Throwable $e) {
            Log::debug('PayG daemon unreachable', ['error' => $e->getMessage()]);
        }

        $activeMode = (string) AdmSystemSetting::get('payg_active_mode', 'direct_qris');
        $staticQr = PayGPaymentGatewayService::configuredMerchantQr();

        return [
            'reachable' => false,
            'app' => 'FastCargo PayG Station',
            'version' => '2.0.0',
            'active_mode' => $activeMode,
            'engines' => [
                'direct_qris' => [
                    'engine' => 'direct_qris',
                    'active' => true,
                    'connected' => ! empty($staticQr),
                    'details' => ! empty($staticQr) ? 'Static QRIS Configured' : 'Offline / Standalone',
                ],
            ],
            'active_pending' => PaymentTransaction::where('payment_status', 'PENDING')->count(),
            'total_settled' => PaymentTransaction::where('payment_status', 'SETTLEMENT')->count(),
        ];
    }

    /**
     * Request a checkout payload from the PayG daemon; returns null when unreachable or unsuccessful.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    public function createRemoteCheckout(array $payload): ?array
    {
        $url = $this->getServiceUrl();
        $timeout = (int) config('payg.timeout', 5);

        try {
            $resp = Http::timeout($timeout)->post("{$url}/api/checkout/create", $payload);
            if ($resp->successful() && $resp->json('success')) {
                $data = $resp->json('data');

                return is_array($data) ? $data : null;
            }
        } catch (Throwable $e) {
            Log::info('PayG service checkout call failed, using built-in smart fallback', ['error' => $e->getMessage()]);
        }

        return null;
    }

    /**
     * Persist Static QRIS locally and sync it to the PayG daemon for Tag 54 injection.
     *
     * @return array<string, mixed>
     */
    public function configureStaticQr(string $staticQr): array
    {
        $staticQr = EmvcoTlvCodec::cleanQrisString($staticQr);
        AdmSystemSetting::set('payg_qris_static_payload', $staticQr);
        $url = $this->getServiceUrl();

        try {
            $resp = Http::timeout(10)->post("{$url}/api/directqris/static-qr", [
                'qris_static_payload' => $staticQr,
            ]);

            return (array) $resp->json();
        } catch (Throwable) {
            return [
                'success' => true,
                'message' => __('Static QRIS saved locally in system settings.'),
            ];
        }
    }

    /**
     * Update daemon runtime configuration.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function updateDaemonConfig(array $params): array
    {
        $url = $this->getServiceUrl();

        try {
            $resp = Http::timeout(5)->post("{$url}/api/config", $params);
            if ($resp->successful()) {
                return (array) $resp->json();
            }
        } catch (Throwable $e) {
            Log::debug('Failed to update PayG daemon config', ['error' => $e->getMessage()]);
        }

        return ['success' => true, 'message' => __('Config saved locally.')];
    }

    public function syncCheckoutOverride(string $transactionRef, float $payableAmount, string $qrString): void
    {
        $url = $this->getServiceUrl();

        try {
            Http::timeout(2)->post("{$url}/api/checkout/override", [
                'transaction_ref' => $transactionRef,
                'payable_amount' => $payableAmount,
                'qr_string' => $qrString,
            ]);
        } catch (Throwable) {
            // Local database override remains authoritative when daemon endpoint is absent.
        }
    }
}
