<?php

namespace App\Modules\Shared\Services\PayG;

use App\Jobs\SendSettledShipmentDocumentsJob;
use App\Jobs\SendWhatsAppNotification;
use App\Modules\Operator\Services\LegExecutionService;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\EscrowSettlementService;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use App\Modules\Shared\Services\UnpaidBookingExpirationService;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use App\Notifications\ShipmentStatusNotification;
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
    ) {}

    /**
     * Process settlement of a transaction within a DB transaction and fund escrow.
     *
     * @param  array<string, mixed>  $gatewayData
     * @return array{success: bool, message: string, invoice?: AdmInvoice, transaction?: PaymentTransaction}
     */
    public function processSettlement(string $transactionRef, array $gatewayData = []): array
    {
        return DB::transaction(function () use ($transactionRef, $gatewayData) {
            $transaction = PaymentTransaction::where('transaction_ref', $transactionRef)->first();
            if (! $transaction) {
                return ['success' => false, 'message' => "Transaction {$transactionRef} not found."];
            }

            if ($transaction->payment_status === 'SETTLEMENT') {
                return [
                    'success' => true,
                    'message' => 'Transaction already settled.',
                    'invoice' => AdmInvoice::with('booking')->find($transaction->invoice_id),
                    'transaction' => $transaction,
                ];
            }

            $invoice = AdmInvoice::with('booking')->find($transaction->invoice_id);
            if ($invoice && ($invoice->isRefundedOrPartial() || $invoice->payment_status === AdmInvoice::STATUS_CANCELLED)) {
                return [
                    'success' => false,
                    'message' => "Invoice {$invoice->invoice_number} is {$invoice->payment_status} and cannot be settled.",
                ];
            }

            if ($invoice && app(UnpaidBookingExpirationService::class)->cancelIfExpired($invoice)) {
                return [
                    'success' => false,
                    'message' => 'Invoice expired and cancelled after the 24-hour payment window.',
                ];
            }

            $now = now();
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

                if ($invoice->booking) {
                    WaNotificationService::notifyCountryPreAlert($invoice->booking);
                    $bookingForChain = $invoice->booking;
                    $settledInvoiceId = $invoice->id;
                    DB::afterCommit(function () use ($bookingForChain, $settledInvoiceId): void {
                        app(LegExecutionService::class)->autoStartBooking($bookingForChain);
                        SendSettledShipmentDocumentsJob::dispatch($settledInvoiceId);
                    });
                }

                $payer = User::find($transaction->payer_user_id);
                if ($payer) {
                    $trackingNo = $invoice->booking?->tracking_number ?? $invoice->invoice_number;
                    $trackUrl = $invoice->booking
                        ? route('customer.bookings.show', $invoice->booking->id, false)
                        : route('customer.invoices.show', $invoice->id, false);

                    try {
                        $payer->notify(new ShipmentStatusNotification(
                            $trackingNo,
                            'PAID_SETTLED',
                            'Payment Confirmed & Escrow Active',
                            "Invoice {$invoice->invoice_number} settled.",
                            $trackUrl
                        ));
                    } catch (\Throwable) {
                    }
                }
                if ($payer && ! empty($payer->phone) && $payer->notificationChannelEnabled('whatsapp')) {
                    $channelLabel = $transaction->payment_channel ?? 'QRIS';
                    $waMsg = "*[FastCargo Payment Settlement]*\n\n"
                        ."Hello {$payer->name},\n"
                        .'Your payment of *IDR '.number_format((float) $transaction->amount, 0, ',', '.').'* '
                        ."via *PayG ({$channelLabel})* for invoice *#{$invoice->invoice_number}* has been confirmed!\n\n"
                        ."Funds are securely held in the FastCargo ASEAN Escrow Ledger and will be released to the operating hub across shipment milestones.\n\n"
                        .'Track shipment: '.url('/track/'.($invoice->booking?->tracking_number ?? ''));

                    SendWhatsAppNotification::dispatch($payer->phone, $waMsg, 'payment_settlement');
                }
            }

            return [
                'success' => true,
                'message' => 'Payment settled and escrow funded successfully.',
                'invoice' => $invoice,
                'transaction' => $transaction,
            ];
        });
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
        return PaymentTransaction::query()
            ->where('payment_status', PaymentTransaction::STATUS_PENDING)
            ->where(function (Builder $q) use ($amount): void {
                $q->where('payable_override_amount', (float) $amount)
                    ->orWhere(function (Builder $q2) use ($amount): void {
                        $q2->whereNull('payable_override_amount')
                            ->where('amount', (float) $amount);
                    });
            })
            ->where('created_at', '>=', now()->subHours(24))
            ->whereHas('invoice', static function (Builder $query): void {
                $query->whereNotIn('payment_status', [
                    AdmInvoice::STATUS_PAID_SETTLED,
                    AdmInvoice::STATUS_CANCELLED,
                    AdmInvoice::STATUS_REFUNDED,
                    AdmInvoice::STATUS_PARTIALLY_REFUNDED,
                ]);
            });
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
        $matchedAmount = $this->extractNotificationAmount($request, $notificationText, $notificationTitle);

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
                'message' => 'Unable to extract a valid positive IDR amount from notification payload.',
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
            $candidates = $this->findPendingTransactionsByAmount($matchedAmount, true);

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
                    'message' => 'No matching pending transaction found.',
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
                    'message' => 'Ambiguous match: multiple unpaid invoices share the exact pending amount within 24 hours.',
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

            $result = $paygService->processSettlement($matchedTx->transaction_ref, $gatewayData);
            if (! $result['success']) {
                return response()->json(['success' => false, 'message' => $result['message']], 404);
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
                'message' => 'Notification matched, payment settled, and escrow funded successfully.',
                'transaction_ref' => $matchedTx->transaction_ref,
                'invoice_id' => $result['invoice']?->id,
                'matched_amount' => $matchedAmount,
                'settlement_status' => 'PAID_SETTLED',
            ]);
        });
    }

    private function extractNotificationAmount(Request $request, string $notificationText, string $notificationTitle): ?int
    {
        $rawAmountInput = $request->input('amount');
        if ($rawAmountInput !== null && $rawAmountInput !== '') {
            if (is_numeric($rawAmountInput)) {
                $numeric = (float) $rawAmountInput;

                return $numeric > 0 && abs($numeric - round($numeric)) < 0.001 ? (int) round($numeric) : null;
            }

            return is_string($rawAmountInput) ? PayGPaymentGatewayService::extractIdrAmount($rawAmountInput) : null;
        }

        $matchedAmount = $notificationText !== '' ? PayGPaymentGatewayService::extractIdrAmount($notificationText) : null;
        if ($matchedAmount === null && $notificationTitle !== '') {
            $matchedAmount = PayGPaymentGatewayService::extractIdrAmount($notificationTitle);
        }

        return $matchedAmount;
    }
}
