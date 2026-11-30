<?php

namespace App\Modules\Admin\Services;

use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\UserTimezoneService;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RefundDisbursementService
{
    public function authorizes(?User $user): bool
    {
        return $user?->isAdmin() && $user->status === 'ACTIVE' && $user->hasRole('finance_admin', 'admin');
    }

    public function record(Request $request, string $id): void
    {
        $actor = $request->user('admin');
        abort_unless($this->authorizes($actor), 403);

        $input = $request->validate([
            'refund_transfer_reference' => ['required', 'string', 'max:120'],
            'refund_transfer_amount' => ['required', 'regex:/^\d{1,14}(?:\.\d{1,2})?$/', 'numeric', 'gt:0'],
            'refund_transferred_at' => ['required', 'date'],
        ]);
        $reference = trim($input['refund_transfer_reference']);
        $transferTime = app(UserTimezoneService::class)->parseLocalInputToUtc($input['refund_transferred_at'], $actor)?->startOfSecond();

        if (! $transferTime || $transferTime->isFuture()) {
            throw ValidationException::withMessages(['refund_transferred_at' => __('Enter a valid transfer time that is not in the future.')]);
        }

        $bookingId = AdmEscrowLedger::findOrFail($id)->cargo_booking_id;
        try {
            DB::transaction(function () use ($actor, $bookingId, $id, $reference, $transferTime, $input, $request): void {
                $booking = OpsCargoBooking::with('shipper')->lockForUpdate()->findOrFail($bookingId);
                $ledger = AdmEscrowLedger::where('cargo_booking_id', $booking->id)->lockForUpdate()->findOrFail($id);
                $state = $ledger->refundDisbursementState();
                if (! in_array($state, ['pending', 'recorded'], true)) {
                    throw ValidationException::withMessages(['refund_transfer_reference' => __('This refund is unavailable for disbursement.')]);
                }
                if ($this->cents((string) $ledger->approved_refund_amount) !== $this->cents((string) $input['refund_transfer_amount'])) {
                    throw ValidationException::withMessages(['refund_transfer_amount' => __('Transfer amount must match the approved refund.')]);
                }
                if ($state === 'recorded') {
                    if ($ledger->refund_transfer_reference === $reference && $ledger->refunded_at->eq($transferTime)) {
                        return;
                    }

                    throw ValidationException::withMessages(['refund_transfer_reference' => __('This refund is unavailable for disbursement.')]);
                }
                if ($transferTime->lt($ledger->refund_approved_at)) {
                    throw ValidationException::withMessages(['refund_transferred_at' => __('Transfer time must be on or after refund approval.')]);
                }

                $amount = $ledger->approved_refund_amount;
                $ledger->update([
                    'refund_transfer_reference' => $reference,
                    'refund_transfer_recorded_by' => $actor->id,
                    'refunded_at' => $transferTime,
                    'refunded_amount' => $amount,
                ]);
                $invoice = AdmInvoice::where('cargo_booking_id', $booking->id)
                    ->where('refund_transaction_ref', $ledger->refund_transaction_ref)
                    ->lockForUpdate()->first();
                if ($invoice) {
                    $invoice->update(['refunded_amount' => $amount, 'refunded_at' => $transferTime]);
                    PaymentTransaction::create([
                        'invoice_id' => $invoice->id,
                        'payer_user_id' => $invoice->user_id ?? $booking->shipper_id,
                        'payment_gateway' => 'ESCROW_LEDGER',
                        'payment_channel' => 'CUSTOMER_REFUND',
                        'transaction_ref' => $ledger->refund_transaction_ref,
                        'amount' => $amount,
                        'payment_status' => PaymentTransaction::STATUS_REFUNDED,
                        'paid_at' => $transferTime,
                        'raw_gateway_payload' => ['transfer_reference' => $reference, 'recorded_by' => $actor->id],
                    ]);
                }

                AuditLogService::record('REFUND_TRANSFER_RECORDED', $ledger->getTable(), $id, [
                    'refund_state' => $state,
                ], [
                    'refund_state' => 'recorded',
                    'approval_reference' => $ledger->refund_transaction_ref,
                    'transfer_reference' => $reference,
                    'transfer_amount_idr' => $amount,
                    'transferred_at' => $transferTime->toIso8601String(),
                ], $request, $actor, 'ADMIN');

                $booking->trackingEvents()->create([
                    'event_type' => 'refund_transfer_recorded',
                    'event_name' => __('tracking.refund_transfer_recorded'),
                    'current_status' => $booking->cargo_status,
                    'source' => 'administrative',
                    'actor_role' => 'finance',
                    'actor_user_id' => $actor->id,
                    'event_timestamp' => $transferTime,
                ]);

                DB::afterCommit(fn () => WaNotificationService::notifyCustomerRefunded(
                    $booking, $ledger->refund_transaction_ref, (float) $amount, (float) $ledger->demurrage_amount,
                    state: 'recorded',
                ));
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            if (! AdmEscrowLedger::where('refund_transfer_reference', $reference)->exists()) {
                throw $exception;
            }

            throw ValidationException::withMessages(['refund_transfer_reference' => __('That transfer reference is already in use.')]);
        }
    }

    private function cents(string $amount): int
    {
        [$units, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return (int) $units * 100 + (int) str_pad($fraction, 2, '0');
    }
}
