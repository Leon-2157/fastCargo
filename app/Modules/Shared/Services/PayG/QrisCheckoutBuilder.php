<?php

namespace App\Modules\Shared\Services\PayG;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\EmvcoQrisService;
use App\Modules\Shared\Services\ExchangeRateService;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use App\Modules\Shared\Services\PilotAudience;
use App\Modules\Shared\Services\UnpaidBookingExpirationService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class QrisCheckoutBuilder
{
    private const ISSUANCE_LOCK = 'payg:qris:issue';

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
        return Cache::lock(self::ISSUANCE_LOCK, 60)->block(10, fn (): array => $this->issueCheckout($invoice, $customer, $options));
    }

    private function issueCheckout(AdmInvoice $invoice, User $customer, array $options): array
    {
        if (! PilotAudience::allowsEmail($customer->email)) {
            throw new MerchantQrUnavailable;
        }
        $amount = (float) $invoice->total_invoice_amount;
        $baseAmount = (int) round($amount);
        $reservedAmounts = $this->reservedPayableAmounts($baseAmount);
        $expiresAt = now()->startOfSecond()->addMinutes(10);
        if ($invoice->payment_status === AdmInvoice::STATUS_UNPAID && $invoice->created_at) {
            $deadline = $invoice->created_at->copy()->addHours(UnpaidBookingExpirationService::EXPIRY_HOURS);
            $expiresAt = $expiresAt->min($deadline);
        }
        if ($expiresAt->lte(now())) {
            throw new RuntimeException('The invoice payment window has expired.');
        }
        $currency = $invoice->currency ?? 'IDR';
        $staticQr = $this->resolveStaticQrPayload();
        $staticMeta = $this->emvco->parseEmvcoMetadata($staticQr);
        if (! $this->emvco->isPilotMerchantQr($staticMeta)) {
            throw new MerchantQrUnavailable;
        }
        $merchant = [
            'merchant_name' => $staticMeta['merchant_name'],
            'merchant_city' => $staticMeta['merchant_city'],
            'acquirer_label' => $staticMeta['acquirer_label'],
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
            'excluded_amounts' => $reservedAmounts,
            'expires_at' => $expiresAt->toIso8601String(),
        ]);

        try {
            $remoteExpiresAt = isset($data['expires_at']) ? Carbon::parse($data['expires_at']) : $expiresAt;
        } catch (\Exception) {
            $data = null;
            $remoteExpiresAt = $expiresAt;
        }
        $code = filter_var($data['unique_code'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 999]]);
        $remote = $code !== false && $remoteExpiresAt->gt(now()) && is_string($data['transaction_ref'] ?? null)
            && filled($data['transaction_ref']) && (float) ($data['payable_amount'] ?? 0) === (float) ($baseAmount + $code)
            && ! in_array($baseAmount + $code, $reservedAmounts, true)
            && ! PaymentTransaction::where('transaction_ref', $data['transaction_ref'])->exists();
        if (! $remote) {
            $code = $this->pickUniqueCode($baseAmount, $reservedAmounts);
        }
        if ($expiresAt->lte(now())) {
            throw new RuntimeException('The invoice payment window has expired.');
        }
        $payableAmount = (float) ($baseAmount + $code);
        $qrString = $this->emvco->injectDynamicAmountIntoStaticQris($staticQr, $payableAmount);

        return $this->persistAndFormat($invoice, $customer, $merchant + [
            'transaction_ref' => $remote ? $data['transaction_ref'] : 'QRIS-'.now()->format('YmdHis').'-'.sprintf('%03d', $code).'-'.Str::upper(Str::random(8)),
            'amount' => $amount, 'payable_amount' => $payableAmount, 'unique_code' => $code,
            'currency' => $currency, 'qr_string' => $qrString, 'qr_svg' => $this->renderQrSvg($qrString),
            'expires_at' => $remote ? $expiresAt->min($remoteExpiresAt) : $expiresAt,
            'payment_url' => '', 'is_mock' => false, 'engine' => 'direct_qris', 'channel' => 'QRIS',
            'gateway_mode' => $remote ? 'DIRECT_QRIS' : 'STANDALONE_DIRECT_QRIS',
            'instructions' => [__('Pay the exact amount shown using the merchant QRIS.')],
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

        if (! PilotAudience::allowsEmail($customer->email)) {
            return null;
        }
        try {
            return $this->lockedCheckout($invoice, $customer, $options, reuse: true);
        } catch (MerchantQrUnavailable) {
            return null;
        }
    }

    public function matchesMerchant(PaymentTransaction $transaction): bool
    {
        $static = $this->resolveStaticQrPayload();
        $payload = $transaction->raw_gateway_payload ?? [];
        $amount = (float) ($transaction->payable_override_amount ?? $transaction->amount);

        return in_array($transaction->payment_channel, PaymentTransaction::QRIS_CHANNELS, true)
            && empty($payload['is_mock']) && $amount > 0
            && $this->emvco->isPilotMerchantQr($this->emvco->parseEmvcoMetadata($static))
            && ($payload['qr_string'] ?? '') === $this->emvco->injectDynamicAmountIntoStaticQris($static, $amount);
    }

    public function currentCheckout(AdmInvoice $invoice): ?array
    {
        if (config('pilot.enabled') && ! PilotAudience::allowsEmail($invoice->user?->email)) {
            return null;
        }
        $transaction = $this->latestCheckoutTransaction($invoice);

        return $transaction && $this->matchesMerchant($transaction) ? $this->formatCheckout($invoice, $transaction) : null;
    }

    private function latestCheckoutTransaction(AdmInvoice $invoice): ?PaymentTransaction
    {
        return $invoice->paymentTransactions()
            ->whereIn('payment_channel', PaymentTransaction::QRIS_CHANNELS)
            ->orderByRaw('CASE WHEN payment_status = ? THEN 0 ELSE 1 END', [PaymentTransaction::STATUS_PENDING])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();
    }

    private function formatCheckout(AdmInvoice $invoice, PaymentTransaction $transaction): array
    {
        $payload = $transaction->raw_gateway_payload ?? [];
        $qrString = (string) ($payload['qr_string'] ?? '');
        $payableAmount = (float) ($transaction->payable_override_amount ?? $transaction->amount);
        $meta = $this->emvco->parseEmvcoMetadata($qrString);
        $baseAmount = (float) $invoice->total_invoice_amount;
        $expiresAt = $transaction->qrisExpiresAt() ?? $transaction->created_at->copy()->addMinutes(10);
        if ($invoice->payment_status === AdmInvoice::STATUS_UNPAID && $invoice->created_at) {
            $expiresAt = $expiresAt->min($invoice->created_at->copy()->addHours(UnpaidBookingExpirationService::EXPIRY_HOURS));
        }

        return [
            'transaction_ref' => $transaction->transaction_ref,
            'amount' => $baseAmount,
            'payable_amount' => $payableAmount,
            'unique_code' => $transaction->payable_override_amount !== null ? 0 : (int) ($payload['unique_code'] ?? max(0, (int) round($payableAmount - $baseAmount))),
            'currency' => $invoice->currency ?? 'IDR',
            'qr_string' => $qrString,
            'qris_payload' => $qrString,
            'qr_svg' => $this->renderQrSvg($qrString),
            'payment_url' => '',
            'expires_at' => $expiresAt,
            'is_active' => $transaction->payment_status === PaymentTransaction::STATUS_PENDING && $expiresAt->gt(now()),
            'is_mock' => (bool) ($payload['is_mock'] ?? false),
            'merchant_name' => $meta['merchant_name'],
            'merchant_city' => $meta['merchant_city'],
            'acquirer_label' => $meta['acquirer_label'],
            'engine' => strtolower((string) $transaction->payment_gateway),
            'channel' => $transaction->payment_channel,
        ];
    }

    public function regenerateCheckout(AdmInvoice $invoice, User $customer, array $options = []): array
    {
        return $this->lockedCheckout($invoice, $customer, $options, reuse: false);
    }

    private function lockedCheckout(AdmInvoice $invoice, User $customer, array $options, bool $reuse): array
    {
        return Cache::lock(self::ISSUANCE_LOCK, 60)->block(10, fn (): array => DB::transaction(function () use ($invoice, $customer, $options, $reuse): array {
            $lockedInvoice = AdmInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            if (in_array($lockedInvoice->payment_status, [AdmInvoice::STATUS_PAID_SETTLED, AdmInvoice::STATUS_CANCELLED], true)
                || $lockedInvoice->isRefundedOrPartial()) {
                throw new RuntimeException('This invoice can no longer be paid.');
            }
            if ($reuse) {
                $existing = $this->currentCheckout($lockedInvoice);
                if ($existing['is_active'] ?? false) {
                    return $existing;
                }
            }
            $checkout = $this->issueCheckout($lockedInvoice, $customer, $options);
            $lockedInvoice->paymentTransactions()
                ->whereIn('payment_channel', PaymentTransaction::QRIS_CHANNELS)
                ->where('payment_status', PaymentTransaction::STATUS_PENDING)
                ->where('transaction_ref', '!=', $checkout['transaction_ref'])
                ->update(['payment_status' => PaymentTransaction::STATUS_EXPIRED]);

            return $checkout;
        }));
    }

    public function allocateUniqueCode(int $baseAmount): int
    {
        return $this->pickUniqueCode($baseAmount, $this->reservedPayableAmounts($baseAmount));
    }

    private function reservedPayableAmounts(int $baseAmount): array
    {
        $range = [$baseAmount + 1, $baseAmount + 999];

        return PaymentTransaction::query()
            ->where('created_at', '>=', now()->subHours(24))
            ->whereIn('payment_channel', PaymentTransaction::QRIS_CHANNELS)
            ->where(fn ($query) => $query->whereBetween('amount', $range)->orWhereBetween('payable_override_amount', $range))
            ->get(['amount', 'payable_override_amount'])
            ->flatMap(static fn (PaymentTransaction $tx): array => [(int) round((float) $tx->amount), (int) round((float) $tx->payable_override_amount)])
            ->merge(app(DiscardedQrisCheckouts::class)->reservedAmounts())
            ->filter(static fn (int $amount): bool => $amount >= $range[0] && $amount <= $range[1])
            ->unique()
            ->values()
            ->all();
    }

    private function pickUniqueCode(int $baseAmount, array $reservedAmounts): int
    {
        $taken = array_fill_keys($reservedAmounts, true);
        for ($offset = 1; $offset <= 999; $offset++) {
            if (! isset($taken[$baseAmount + $offset])) {
                return $offset;
            }
        }

        throw new RuntimeException('No unique QRIS amount is available.');
    }

    public function buildEmvcoPayload(string $ref, float $amount, string $merchantName): string
    {
        $staticQr = $this->resolveStaticQrPayload();
        if (! $this->emvco->isPilotMerchantQr($this->emvco->parseEmvcoMetadata($staticQr))) {
            throw new MerchantQrUnavailable;
        }

        return $this->emvco->injectDynamicAmountIntoStaticQris($staticQr, $amount);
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

        return PaymentTransaction::create([
            'transaction_ref' => $ref,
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
        $raw = PayGPaymentGatewayService::configuredMerchantQr();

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
