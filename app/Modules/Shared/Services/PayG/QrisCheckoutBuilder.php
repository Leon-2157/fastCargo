<?php

namespace App\Modules\Shared\Services\PayG;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\EmvcoQrisService;
use App\Modules\Shared\Services\ExchangeRateService;
use App\Modules\Shared\Services\UnpaidBookingExpirationService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Carbon\Carbon;

class QrisCheckoutBuilder
{
    public function __construct(
        protected EmvcoQrisService $emvco,
        protected PayGDaemonClient $daemonClient,
    ) {}

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function generateCheckout(AdmInvoice $invoice, User $customer, array $options = []): array
    {
        $amount = (float) $invoice->total_invoice_amount;
        $currency = $invoice->currency ?? 'IDR';
        $staticQr = $this->resolveStaticQrPayload();
        $hasValidStaticQr = $staticQr !== '' && $this->emvco->isValidEmvcoQris($staticQr);
        $staticMeta = $hasValidStaticQr ? $this->emvco->parseEmvcoMetadata($staticQr) : null;
        $merchant = [
            'merchant_name' => $staticMeta['merchant_name'] ?? 'FASTCARGO ASEAN LOGISTICS',
            'merchant_city' => $staticMeta['merchant_city'] ?? 'JAKARTA',
            'acquirer_label' => $staticMeta['acquirer_label'] ?? 'Direct QRIS',
            'static_qr_hash' => md5($staticQr),
        ];

        $data = $this->daemonClient->createRemoteCheckout([
            'invoice_number' => $invoice->invoice_number,
            'amount' => $amount,
            'currency' => $currency,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => $customer->phone ?? '',
            'country' => $options['country'] ?? 'Indonesia',
            'engine_preference' => $options['engine'] ?? AdmSystemSetting::get('payg_active_mode', 'direct_qris'),
            'channel_preference' => $options['channel'] ?? 'qris',
            'merchant_name' => $merchant['merchant_name'],
        ]);

        if ($data !== null) {
            $payableAmount = (float) ($data['payable_amount'] ?? $amount);
            $qrString = (string) ($data['qr_string'] ?? '');
            $qrSvg = (string) ($data['qr_svg'] ?? '');
            $isMock = (bool) ($data['is_mock'] ?? false);

            // Override synthetic/stale daemon QRIS with real merchant EMVCo tags when configured in DB.
            if ($staticMeta !== null) {
                $qrMeta = $qrString !== '' ? $this->emvco->parseEmvcoMetadata($qrString) : null;
                if ($qrMeta === null || ! $qrMeta['valid'] || ($qrMeta['merchant_name'] ?? '') !== $merchant['merchant_name'] || ($qrMeta['nmid'] ?? '') !== ($staticMeta['nmid'] ?? '') || (int) ($qrMeta['amount'] ?? 0) !== (int) round($payableAmount)) {
                    $qrString = $this->emvco->injectDynamicAmountIntoStaticQris($staticQr, $payableAmount);
                    $qrSvg = $this->renderQrSvg($qrString);
                    $isMock = false;
                }
            }

            $resolvedEngine = strtolower((string) ($data['engine'] ?? 'direct_qris'));
            if ($resolvedEngine === 'sgpay') {
                $resolvedEngine = 'direct_qris';
            }

            return $this->persistAndFormat($invoice, $customer, $merchant + [
                'transaction_ref' => (string) $data['transaction_ref'],
                'amount' => $amount,
                'payable_amount' => $payableAmount,
                'unique_code' => (int) ($data['unique_code'] ?? 0),
                'currency' => $currency,
                'qr_string' => $qrString,
                'qr_svg' => ($qrSvg === '' && $qrString !== '') ? $this->renderQrSvg($qrString) : $qrSvg,
                'payment_url' => (string) ($data['payment_url'] ?? ''),
                'expires_at' => isset($data['expires_at']) ? Carbon::parse($data['expires_at']) : now()->addMinutes(15),
                'is_mock' => $isMock,
                'engine' => $resolvedEngine,
                'channel' => (string) ($data['channel'] ?? 'QRIS'),
                'instructions' => $data['instructions'] ?? [],
            ]);
        }

        $baseAmount = (int) round($amount);
        $uniqueCode = $this->allocateUniqueCode($baseAmount);
        $payableAmount = (float) ($baseAmount + $uniqueCode);
        $ref = 'QRIS-'.date('YmdHis').'-'.sprintf('%03d', $uniqueCode);
        $qrString = $this->buildEmvcoPayload($ref, $payableAmount, $merchant['merchant_name']);

        return $this->persistAndFormat($invoice, $customer, $merchant + [
            'transaction_ref' => $ref,
            'amount' => $amount,
            'payable_amount' => $payableAmount,
            'unique_code' => $uniqueCode,
            'currency' => $currency,
            'qr_string' => $qrString,
            'qr_svg' => $this->renderQrSvg($qrString),
            'payment_url' => '',
            'expires_at' => now()->addMinutes(15),
            'is_mock' => ! $hasValidStaticQr,
            'engine' => (string) ($options['engine'] ?? 'direct_qris'),
            'channel' => 'QRIS',
            'gateway_mode' => $hasValidStaticQr ? 'STANDALONE_DIRECT_QRIS' : 'STANDALONE_FALLBACK',
            'instructions' => [
                'Scan the dynamic QRIS using any Indonesian e-wallet or banking app.',
                'Transfer the exact total amount including the unique verification code.',
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>|null
     */
    public function resolveOrGenerateCheckout(AdmInvoice $invoice, User $customer, array $options = []): ?array
    {
        if (in_array($invoice->payment_status, [AdmInvoice::STATUS_PAID_SETTLED, AdmInvoice::STATUS_CANCELLED], true) || $invoice->isRefundedOrPartial()) {
            return null;
        }
        if (app(UnpaidBookingExpirationService::class)->cancelIfExpired($invoice)) {
            return null;
        }

        $currentStaticHash = md5($this->resolveStaticQrPayload());
        $existingTx = $invoice->paymentTransactions()->where('payment_status', PaymentTransaction::STATUS_PENDING)->orderByDesc('created_at')->orderByDesc('id')->first();

        if ($existingTx) {
            $payload = (array) ($existingTx->raw_gateway_payload ?? []);
            $storedQrString = (string) ($payload['qr_string'] ?? '');
            $expiresAt = isset($payload['expires_at']) ? Carbon::parse($payload['expires_at']) : null;

            if ($expiresAt !== null && $expiresAt->isPast()) {
                $existingTx->update(['payment_status' => PaymentTransaction::STATUS_EXPIRED]);
            } elseif ($storedQrString !== '' && ((string) ($payload['static_qr_hash'] ?? '') === $currentStaticHash || $existingTx->payable_override_amount !== null) && ($expiresAt === null || ($expiresAt->isFuture() && $expiresAt->gt(now()->addMinute())))) {
                $payableAmount = (float) ($existingTx->payable_override_amount ?? $existingTx->amount);
                $baseAmount = (float) $invoice->total_invoice_amount;

                return [
                    'transaction_ref' => $existingTx->transaction_ref,
                    'amount' => $baseAmount,
                    'payable_amount' => $payableAmount,
                    'unique_code' => $existingTx->payable_override_amount !== null ? 0 : (int) ($payload['unique_code'] ?? max(0, (int) round($payableAmount - $baseAmount))),
                    'currency' => $invoice->currency ?? 'IDR',
                    'qr_string' => $storedQrString,
                    'qris_payload' => $storedQrString,
                    'qr_svg' => $this->renderQrSvg($storedQrString),
                    'payment_url' => (string) ($payload['payment_url'] ?? ''),
                    'expires_at' => $expiresAt,
                    'is_mock' => (bool) ($payload['is_mock'] ?? false),
                    'merchant_name' => (string) ($payload['merchant_name'] ?? 'FASTCARGO ASEAN LOGISTICS'),
                    'merchant_city' => (string) ($payload['merchant_city'] ?? 'JAKARTA'),
                    'acquirer_label' => (string) ($payload['acquirer_label'] ?? 'Direct QRIS'),
                    'engine' => strtolower((string) ($existingTx->payment_gateway ?? 'direct_qris')),
                    'channel' => (string) ($existingTx->payment_channel ?? 'QRIS'),
                ];
            }
        }

        return $this->generateCheckout($invoice, $customer, $options);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function regenerateCheckout(AdmInvoice $invoice, User $customer, array $options = []): array
    {
        PaymentTransaction::where('invoice_id', $invoice->id)
            ->where('payment_status', PaymentTransaction::STATUS_PENDING)
            ->update(['payment_status' => PaymentTransaction::STATUS_EXPIRED]);

        return $this->generateCheckout($invoice, $customer, $options);
    }

    public function allocateUniqueCode(int $baseAmount): int
    {
        $takenLookup = array_flip(
            PaymentTransaction::query()
                ->where('payment_status', PaymentTransaction::STATUS_PENDING)
                ->where('created_at', '>=', now()->subHours(24))
                ->pluck('amount')
                ->map(static fn (mixed $val): int => (int) round((float) $val))
                ->all()
        );

        for ($attempt = 0; $attempt < 50; $attempt++) {
            $candidate = random_int(1, 999);
            if (! isset($takenLookup[$baseAmount + $candidate])) {
                return $candidate;
            }
        }
        for ($candidate = 1; $candidate <= 999; $candidate++) {
            if (! isset($takenLookup[$baseAmount + $candidate])) {
                return $candidate;
            }
        }

        return random_int(1, 999);
    }

    public function buildEmvcoPayload(string $ref, float $amount, string $merchantName): string
    {
        $staticQr = $this->resolveStaticQrPayload();
        if ($staticQr !== '' && $this->emvco->isValidEmvcoQris($staticQr)) {
            return $this->emvco->injectDynamicAmountIntoStaticQris($staticQr, $amount);
        }

        $amountStr = (string) max(1, (int) round($amount));
        $body = '00020101021226580014ID.DANA.WWW011893600911002233445551440014ID.LINKAJA.WWW0118936009110022334455'
            .'52045411530336054'.sprintf('%02d', strlen($amountStr)).$amountStr.'5802ID'
            .'59'.sprintf('%02d', strlen($merchantName)).$merchantName.'6007JAKARTA'
            .'62'.sprintf('%02d', strlen($ref) + 4).'07'.sprintf('%02d', strlen($ref)).$ref.'6304';

        return $body.EmvcoTlvCodec::calculateCrc16Ccitt($body);
    }

    public function renderQrSvg(string $qrString): string
    {
        return trim($qrString) === '' ? '' : (new Writer(new ImageRenderer(new RendererStyle(280, 1), new SvgImageBackEnd)))->writeString($qrString);
    }

    /**
     * @param  array<string, mixed>  $rawPayload
     */
    public function recordPendingTransaction(AdmInvoice $invoice, User $customer, string $ref, float $payableAmount, string $engine, string $channel, array $rawPayload): PaymentTransaction
    {
        $fx = app(ExchangeRateService::class);
        $displayCurrency = $fx->normalizeCurrency((string) ($invoice->currency_code ?? $fx->activeCurrency()));
        $fxSnapshot = $fx->convertFromIdr($payableAmount, $displayCurrency);

        return PaymentTransaction::updateOrCreate(['transaction_ref' => $ref], [
            'invoice_id' => $invoice->id,
            'payer_user_id' => $customer->id,
            'payment_gateway' => strtoupper($engine),
            'payment_channel' => strtoupper($channel),
            'amount' => $payableAmount,
            'currency_code' => $displayCurrency,
            'exchange_rate_snapshot' => $fxSnapshot['rate_to_idr'],
            'display_amount' => $fxSnapshot['amount'],
            'payment_status' => 'PENDING',
            'raw_gateway_payload' => $rawPayload,
        ]);
    }

    private function resolveStaticQrPayload(): string
    {
        $raw = AdmSystemSetting::get('payg_qris_static_payload')
            ?? AdmSystemSetting::get('payg_sgpay_static_qr', '');

        return EmvcoTlvCodec::cleanQrisString((string) $raw);
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    private function persistAndFormat(AdmInvoice $invoice, User $customer, array $ctx): array
    {
        $raw = array_filter([
            'merchant_name' => $ctx['merchant_name'],
            'merchant_city' => $ctx['merchant_city'],
            'acquirer_label' => $ctx['acquirer_label'],
            'static_qr_hash' => $ctx['static_qr_hash'],
            'gateway_mode' => $ctx['gateway_mode'] ?? null,
            'unique_code' => $ctx['unique_code'],
            'qr_string' => $ctx['qr_string'],
            'payment_url' => $ctx['payment_url'],
            'is_mock' => $ctx['is_mock'],
            'expires_at' => $ctx['expires_at']->toIso8601String(),
        ], static fn (mixed $v): bool => $v !== null);

        $this->recordPendingTransaction($invoice, $customer, $ctx['transaction_ref'], $ctx['payable_amount'], $ctx['engine'], $ctx['channel'], $raw);
        unset($ctx['gateway_mode'], $ctx['static_qr_hash']);

        return $ctx + ['qris_payload' => $ctx['qr_string']];
    }
}
