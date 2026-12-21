<?php

namespace App\Modules\Shared\Services\PayG;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\EmvcoQrisService;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use App\Modules\Shared\Services\PilotAudience;
use App\Modules\Shared\Services\UnpaidBookingExpirationService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Carbon\Carbon;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;

class QrisCheckoutBuilder
{
    public const ISSUANCE_LOCK = 'payg:qris:issue';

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
        return $this->lockedCheckout($invoice, $customer, $options);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function withIssuanceTransaction(Closure $callback, int $attempts = 1): mixed
    {
        // Laravel's test transaction manager treats its isolation wrapper as outside the application transaction.
        $level = DB::transactionLevel();
        if ($level !== 0 && ! app('db.transactions')->afterCommitCallbacksShouldBeExecuted($level)) {
            throw new LogicException('The QRIS issuance lock must be acquired before opening a database transaction.');
        }

        // Enter before taking DB row locks, and release only after the outer transaction finishes.
        return Cache::lock(self::ISSUANCE_LOCK, 60)->block(10, fn () => DB::transaction($callback, $attempts));
    }

    /**
     * @param  Closure(): (AdmInvoice|null)  $prepareInvoice  Locks booking then invoice, or returns null to skip QRIS.
     */
    public function checkoutWithPreparation(User $customer, bool $regenerate, Closure $prepareInvoice): ?array
    {
        return self::withIssuanceTransaction(function () use ($customer, $regenerate, $prepareInvoice): ?array {
            $invoice = $prepareInvoice();
            if (! $invoice) {
                return null;
            }

            $checkout = fn (): array => $this->checkoutForLockedInvoice($invoice, $customer, []);

            return $regenerate ? $checkout() : $this->resolveCheckout($invoice, $customer, $checkout);
        }, 3);
    }

    private function issueCheckout(AdmInvoice $invoice, User $customer, array $options): array
    {
        $currency = $invoice->currency ?? 'IDR';
        $storedAmount = (string) $invoice->total_invoice_amount;
        if ($currency !== 'IDR' || ! preg_match('/\A[1-9][0-9]{0,12}\.00\z/', $storedAmount)) {
            throw new MerchantQrUnavailable(__('QRIS requires a positive whole-rupiah invoice total. Contact support for payment.'));
        }
        $amount = (float) $storedAmount;
        $expiresAt = now()->startOfSecond()->addMinutes(10);
        if ($deadline = app(UnpaidBookingExpirationService::class)->paymentDeadline($invoice)) {
            $expiresAt = $expiresAt->min($deadline);
        }
        if ($expiresAt->lte(now())) {
            throw new RuntimeException('The invoice payment window has expired.');
        }
        $staticQr = $this->resolveStaticQrPayload();
        $staticMeta = $this->emvco->parseEmvcoMetadata($staticQr);
        if (! $this->emvco->isPilotMerchantQr($staticMeta)) {
            throw new MerchantQrUnavailable;
        }
        $tags = $this->emvco->parseEmvcoTlv($staticQr);
        if (array_intersect_key($tags, array_flip([55, 56, 57])) !== []) {
            throw new MerchantQrUnavailable(__('Merchant QRIS with a convenience fee cannot be used for exact invoice payment.'));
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
            'expires_at' => $expiresAt->toIso8601String(),
        ]);

        try {
            $remoteExpiresAt = isset($data['expires_at']) ? Carbon::parse($data['expires_at']) : $expiresAt;
        } catch (\Exception) {
            $data = null;
            $remoteExpiresAt = $expiresAt;
        }
        $qrString = $this->emvco->injectDynamicAmountIntoStaticQris($staticQr, $amount);
        $remote = in_array($data['unique_code'] ?? null, [0, '0'], true)
            && is_numeric($data['amount'] ?? null) && (float) $data['amount'] === $amount
            && is_numeric($data['payable_amount'] ?? null) && (float) $data['payable_amount'] === $amount
            && ($data['qr_string'] ?? null) === $qrString && ($data['is_mock'] ?? null) === false
            && $remoteExpiresAt->gt(now()) && is_string($data['transaction_ref'] ?? null)
            && filled($data['transaction_ref'])
            && ! PaymentTransaction::where('transaction_ref', $data['transaction_ref'])->exists();
        if ($expiresAt->lte(now())) {
            throw new RuntimeException('The invoice payment window has expired.');
        }

        return $this->persistAndFormat($invoice, $customer, $merchant + [
            'transaction_ref' => $remote ? $data['transaction_ref'] : 'QRIS-'.now()->format('YmdHis').'-'.Str::upper(Str::random(16)),
            'amount' => $amount, 'payable_amount' => $amount, 'unique_code' => 0,
            'is_active' => true,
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
        return $this->resolveCheckout($invoice, $customer, fn (): array => $this->lockedCheckout($invoice, $customer, $options));
    }

    private function resolveCheckout(AdmInvoice $invoice, User $customer, Closure $checkout): ?array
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
            return $checkout();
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
            && empty($payload['is_mock']) && $amount > 0 && floor($amount) === $amount
            && $this->emvco->isPilotMerchantQr($this->emvco->parseEmvcoMetadata($static))
            && ($payload['qr_string'] ?? '') === $this->emvco->injectDynamicAmountIntoStaticQris($static, $amount);
    }

    public function currentCheckout(AdmInvoice $invoice): ?array
    {
        if (config('pilot.enabled') && ! PilotAudience::allowsEmail($invoice->user?->email)) {
            return null;
        }
        $transaction = QrisCheckoutTransactions::active($invoice) ?? QrisCheckoutTransactions::latest($invoice);

        return $transaction && $this->matchesMerchant($transaction) ? $this->formatCheckout($invoice, $transaction) : null;
    }

    private function formatCheckout(AdmInvoice $invoice, PaymentTransaction $transaction): array
    {
        $payload = $transaction->raw_gateway_payload ?? [];
        $qrString = (string) ($payload['qr_string'] ?? '');
        $payableAmount = (float) ($transaction->payable_override_amount ?? $transaction->amount);
        $meta = $this->emvco->parseEmvcoMetadata($qrString);
        $baseAmount = (float) $invoice->total_invoice_amount;
        $expiresAt = $transaction->qrisExpiresAt() ?? $transaction->created_at->copy()->addMinutes(10);
        if ($deadline = app(UnpaidBookingExpirationService::class)->paymentDeadline($invoice)) {
            $expiresAt = $expiresAt->min($deadline);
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
        return $this->lockedCheckout($invoice, $customer, $options);
    }

    private function lockedCheckout(AdmInvoice $invoice, User $customer, array $options): array
    {
        if (! PilotAudience::allowsEmail($customer->email)) {
            throw new MerchantQrUnavailable;
        }

        return self::withIssuanceTransaction(function () use ($invoice, $customer, $options): array {
            $lockedInvoice = AdmInvoice::query()->lockForUpdate()->findOrFail($invoice->id);

            return $this->checkoutForLockedInvoice($lockedInvoice, $customer, $options);
        });
    }

    private function checkoutForLockedInvoice(AdmInvoice $invoice, User $customer, array $options): array
    {
        if (! PilotAudience::allowsEmail($customer->email)) {
            throw new MerchantQrUnavailable;
        }
        if ($invoice->awaiting_customs_review
            || in_array($invoice->payment_status, [AdmInvoice::STATUS_PAID_SETTLED, AdmInvoice::STATUS_CANCELLED], true)
            || $invoice->isRefundedOrPartial()) {
            throw new RuntimeException('This invoice can no longer be paid.');
        }
        // Do not replace a QR already shown to a payer, including legacy amounts.
        $transaction = QrisCheckoutTransactions::active($invoice);
        if ($transaction) {
            if (! $this->matchesMerchant($transaction)) {
                throw new MerchantQrUnavailable;
            }
            $existing = $this->formatCheckout($invoice, $transaction);
            if ($existing['is_active']) {
                return $existing;
            }
        }
        $checkout = $this->issueCheckout($invoice, $customer, $options);
        $invoice->paymentTransactions()
            ->whereIn('payment_channel', PaymentTransaction::QRIS_CHANNELS)
            ->where('payment_status', PaymentTransaction::STATUS_PENDING)
            ->where('transaction_ref', '!=', $checkout['transaction_ref'])
            ->update(['payment_status' => PaymentTransaction::STATUS_EXPIRED]);

        return $checkout;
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
        return QrisCheckoutTransactions::recordPending($invoice, $customer, $ref, $payableAmount, $engine, $channel, $rawPayload);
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
