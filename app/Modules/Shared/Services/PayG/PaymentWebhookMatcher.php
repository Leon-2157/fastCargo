<?php

namespace App\Modules\Shared\Services\PayG;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\EscrowSettlementService;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use App\Modules\Shared\Services\PilotAudience;
use App\Modules\Shared\Services\UnpaidBookingExpirationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentWebhookMatcher
{
    public function __construct(
        protected EscrowSettlementService $escrowService,
        protected ?SettlementNotifier $settlementNotifier = null,
    ) {
        $this->settlementNotifier ??= new SettlementNotifier;
    }

    /**
     * Process settlement of a transaction within a DB transaction and fund escrow.
     *
     * @param  array<string, mixed>  $gatewayData
     * @return array{success: bool, message: string, invoice?: AdmInvoice, transaction?: PaymentTransaction}
     */
    public function processSettlement(string $transactionRef, array $gatewayData = [], bool $requireMerchantQr = false): array
    {
        return DB::transaction(function () use ($transactionRef, $gatewayData, $requireMerchantQr) {
            $lookup = PaymentTransaction::where('transaction_ref', $transactionRef);
            $invoice = AdmInvoice::with('booking')
                ->where('id', '=', (clone $lookup)->select('invoice_id'))
                ->lockForUpdate()
                ->first();
            $transaction = $lookup->lockForUpdate()->first();
            if (! $transaction) {
                $discarded = app(DiscardedQrisCheckouts::class)->find($transactionRef);
                if ($discarded) {
                    AuditLogService::record('PAYG_WEBHOOK_RECONCILIATION_REQUIRED', 'PaymentTransaction', null, null, $discarded, actorType: 'SYSTEM');

                    return ['success' => false, 'message' => __('QRIS checkout was discarded. Manual reconciliation is required.')];
                }

                return ['success' => false, 'message' => __('Transaction :ref not found.', ['ref' => $transactionRef])];
            }

            if ($transaction->payment_status === 'SETTLEMENT') {
                return [
                    'success' => true,
                    'message' => __('Transaction already settled.'),
                    'newly_settled' => false,
                    'invoice' => $invoice,
                    'transaction' => $transaction,
                ];
            }

            if (config('pilot.enabled') && ! PilotAudience::allowsEmail($invoice?->user?->email)) {
                return ['success' => false, 'message' => __('Payment requires manual reconciliation outside the pilot.')];
            }

            if ($requireMerchantQr && (! $invoice || ! app(QrisCheckoutBuilder::class)->matchesMerchant($transaction))) {
                AuditLogService::record('PAYG_WEBHOOK_RECONCILIATION_REQUIRED', 'PaymentTransaction', (string) $transaction->id, null, [
                    'reason' => 'merchant_qr_unverified',
                ], actorType: 'SYSTEM');

                return ['success' => false, 'message' => __('QRIS merchant could not be verified. Manual reconciliation is required.')];
            }

            if (isset($gatewayData['matched_amount']) && (float) $gatewayData['matched_amount'] !== (float) ($transaction->payable_override_amount ?? $transaction->amount)) {
                return ['success' => false, 'message' => __('QRIS amount changed. Manual reconciliation is required.')];
            }

            if ($transaction->hasExpiredQris()) {
                AuditLogService::record('PAYG_WEBHOOK_RECONCILIATION_REQUIRED', 'PaymentTransaction', (string) $transaction->id, null, [
                    'transaction_ref' => $transactionRef,
                    'invoice_id' => $transaction->invoice_id,
                    'matched_amount' => $transaction->payable_override_amount ?? $transaction->amount,
                ], actorType: 'SYSTEM');

                return ['success' => false, 'message' => __('QRIS has expired. Manual reconciliation is required.')];
            }

            if ($invoice && ($invoice->isRefundedOrPartial() || in_array($invoice->payment_status, [AdmInvoice::STATUS_CANCELLED, AdmInvoice::STATUS_PAID_SETTLED], true))) {
                return [
                    'success' => false,
                    'message' => __('Invoice :invoice is :status and cannot be settled.', [
                        'invoice' => $invoice->invoice_number,
                        'status' => $invoice->payment_status,
                    ]),
                ];
            }

            if ($invoice && app(UnpaidBookingExpirationService::class)->cancelIfExpired($invoice)) {
                return [
                    'success' => false,
                    'message' => __('Invoice expired and cancelled after the 24-hour payment window.'),
                ];
            }

            $now = now();
            $gatewayData = array_diff_key($gatewayData, array_flip(['qr_string', 'is_mock', 'expires_at', 'static_qr_hash', 'unique_code']));
            $transaction->update([
                'payment_status' => 'SETTLEMENT',
                'paid_at' => $now,
                'raw_gateway_payload' => array_merge($transaction->raw_gateway_payload ?? [], $gatewayData, [
                    'settled_at' => $now->toIso8601String(),
                ]),
            ]);

            if ($invoice) {
                $invoice->update([
                    'payment_status' => 'PAID_SETTLED',
                    'paid_at' => $now,
                ]);

                $this->escrowService->fundEscrowFromPaidInvoice($invoice);
                DB::afterCommit(fn () => $this->settlementNotifier->notifySettled($invoice, $transaction));
            }

            return [
                'success' => true,
                'message' => __('Payment settled and escrow funded successfully.'),
                'newly_settled' => true,
                'invoice' => $invoice,
                'transaction' => $transaction,
            ];
        }, 3);
    }

    /**
     * Query pending 24h transactions for unpaid invoices matching an exact integer IDR amount.
     *
     * @return Collection<int, PaymentTransaction>
     */
    public function findPendingTransactionsByAmount(int $amount, bool $lockForUpdate = false): Collection
    {
        $query = $this->pendingAmountBaseQuery($amount)
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->get();
    }

    public function countDistinctPendingInvoicesByAmount(int $amount): int
    {
        return $this->pendingAmountBaseQuery($amount)
            ->distinct('invoice_id')
            ->count('invoice_id');
    }

    /**
     * @return Builder<PaymentTransaction>
     */
    private function pendingAmountBaseQuery(int $amount): Builder
    {
        return $this->recentTransactionsByAmount($amount)
            ->whereIn('payment_channel', PaymentTransaction::QRIS_CHANNELS)
            ->where('payment_status', PaymentTransaction::STATUS_PENDING)
            ->whereHas('invoice', static function (Builder $query): void {
                $query->whereNotIn('payment_status', [
                    AdmInvoice::STATUS_PAID_SETTLED,
                    AdmInvoice::STATUS_CANCELLED,
                    AdmInvoice::STATUS_REFUNDED,
                    AdmInvoice::STATUS_PARTIALLY_REFUNDED,
                ]);
            });
    }

    private function recentTransactionsByAmount(int $amount, bool $includeOriginalAmount = false): Builder
    {
        return PaymentTransaction::query()
            ->where(function (Builder $q) use ($amount, $includeOriginalAmount): void {
                $q->where('payable_override_amount', (float) $amount)
                    ->orWhere(function (Builder $q2) use ($amount, $includeOriginalAmount): void {
                        $q2->where('amount', (float) $amount);
                        if (! $includeOriginalAmount) {
                            $q2->whereNull('payable_override_amount');
                        }
                    });
            })
            ->where('created_at', '>=', now()->subHours(24));
    }

    /**
     * Auto-match an incoming mobile notification webhook to a unique 24h pending transaction by exact IDR amount.
     */
    public function matchNotificationWebhook(Request $request, PayGPaymentGatewayService $paygService): JsonResponse
    {
        $notificationText = trim((string) (
            $request->input('notification_text')
            ?? $request->input('text')
            ?? $request->input('message')
            ?? $request->input('body')
            ?? ''
        ));
        $notificationTitle = trim((string) ($request->input('title') ?? ''));
        $appPackage = trim((string) ($request->input('app_package') ?? $request->input('package') ?? ''));
        $matchedAmount = NotificationAmountExtractor::extractFromRequest($request, $notificationText, $notificationTitle);

        if ($matchedAmount === null || $matchedAmount <= 0) {
            Log::warning('PayG notification webhook rejected: could not parse positive IDR amount', [
                'notification_text' => $notificationText,
                'title' => $notificationTitle,
                'app_package' => $appPackage,
            ]);
            AuditLogService::record('PAYG_WEBHOOK_UNPARSABLE_AMOUNT', 'PaymentWebhook', null, null, [
                'notification_text' => $notificationText,
                'notification_title' => $notificationTitle,
                'app_package' => $appPackage,
            ], $request, null, 'SYSTEM');

            return response()->json([
                'success' => false,
                'message' => __('Unable to extract a valid positive IDR amount from notification payload.'),
            ], 422);
        }

        return DB::transaction(function () use (
            $request,
            $paygService,
            $matchedAmount,
            $notificationText,
            $notificationTitle,
            $appPackage
        ): JsonResponse {
            $expiredRefs = $this->recentTransactionsByAmount($matchedAmount, includeOriginalAmount: true)
                ->whereIn('payment_channel', PaymentTransaction::QRIS_CHANNELS)
                ->whereIn('payment_status', [PaymentTransaction::STATUS_PENDING, PaymentTransaction::STATUS_EXPIRED, PaymentTransaction::STATUS_FAILED, 'CANCELLED'])
                ->get()
                ->filter(fn (PaymentTransaction $transaction): bool => $transaction->hasExpiredQris())
                ->pluck('transaction_ref')
                ->all();

            $expiredRefs = array_merge($expiredRefs, app(DiscardedQrisCheckouts::class)->referencesByAmount($matchedAmount));
            if ($expiredRefs !== []) {
                AuditLogService::record('PAYG_WEBHOOK_RECONCILIATION_REQUIRED', 'PaymentWebhook', null, null, [
                    'matched_amount' => $matchedAmount,
                    'expired_transaction_refs' => $expiredRefs,
                    'app_package' => $appPackage,
                ], $request, null, 'SYSTEM');

                return response()->json([
                    'success' => false,
                    'message' => __('Amount matches an expired QRIS. Manual reconciliation is required.'),
                ], 409);
            }

            $candidates = $this->findPendingTransactionsByAmount($matchedAmount);

            if ($candidates->isEmpty()) {
                Log::info('PayG notification webhook unmatched', ['matched_amount' => $matchedAmount, 'app_package' => $appPackage]);
                AuditLogService::record('PAYG_WEBHOOK_UNMATCHED', 'PaymentWebhook', null, null, [
                    'matched_amount' => $matchedAmount,
                    'notification_text' => $notificationText,
                    'notification_title' => $notificationTitle,
                    'app_package' => $appPackage,
                ], $request, null, 'SYSTEM');

                return response()->json([
                    'success' => false,
                    'message' => __('No matching pending transaction found.'),
                    'matched_amount' => $matchedAmount,
                ], 404);
            }

            $distinctInvoiceIds = $candidates->pluck('invoice_id')->filter()->unique()->values();
            if ($distinctInvoiceIds->count() > 1) {
                Log::warning('PayG notification webhook ambiguous amount match across multiple invoices', [
                    'matched_amount' => $matchedAmount,
                    'invoice_ids' => $distinctInvoiceIds->all(),
                ]);
                AuditLogService::record('PAYG_WEBHOOK_AMBIGUOUS_MATCH', 'PaymentWebhook', null, null, [
                    'matched_amount' => $matchedAmount,
                    'candidate_invoice_ids' => $distinctInvoiceIds->all(),
                    'candidate_transaction_refs' => $candidates->pluck('transaction_ref')->all(),
                    'notification_text' => $notificationText,
                    'app_package' => $appPackage,
                ], $request, null, 'SYSTEM');

                return response()->json([
                    'success' => false,
                    'message' => __('Ambiguous match: multiple unpaid invoices share the exact pending amount within 24 hours.'),
                    'matched_amount' => $matchedAmount,
                    'candidate_count' => $distinctInvoiceIds->count(),
                ], 409);
            }

            $matchedTx = $candidates->first();
            $gatewayData = array_merge($request->all(), [
                'source' => 'MOBILE_NOTIFICATION_WEBHOOK',
                'matched_amount' => $matchedAmount,
                'notification_text' => $notificationText,
                'notification_title' => $notificationTitle,
                'app_package' => $appPackage,
                'matched_at' => now()->toIso8601String(),
            ]);

            $result = $paygService->processSettlement($matchedTx->transaction_ref, $gatewayData, requireMerchantQr: true);
            if (! $result['success']) {
                return response()->json(['success' => false, 'message' => $result['message']], 404);
            }

            if (! $result['newly_settled']) {
                return response()->json(['success' => true, 'status' => 'duplicate']);
            }

            AuditLogService::record('PAYG_WEBHOOK_AUTO_MATCHED', 'PaymentTransaction', (string) $matchedTx->id, ['payment_status' => PaymentTransaction::STATUS_PENDING], [
                'payment_status' => PaymentTransaction::STATUS_SETTLEMENT,
                'transaction_ref' => $matchedTx->transaction_ref,
                'invoice_id' => $result['invoice']?->id,
                'matched_amount' => $matchedAmount,
                'app_package' => $appPackage,
            ], $request, null, 'SYSTEM');

            return response()->json([
                'success' => true,
                'message' => __('Notification matched, payment settled, and escrow funded successfully.'),
                'transaction_ref' => $matchedTx->transaction_ref,
                'invoice_id' => $result['invoice']?->id,
                'matched_amount' => $matchedAmount,
                'settlement_status' => 'PAID_SETTLED',
            ]);
        }, 3);
    }
}
