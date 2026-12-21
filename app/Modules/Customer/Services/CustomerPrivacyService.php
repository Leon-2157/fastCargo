<?php

namespace App\Modules\Customer\Services;

use App\Modules\Shared\Models\AdmCorporateCreditLedger;
use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\CustomerCreditLedger;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerPrivacyService
{
    public function export(User $user): array
    {
        return [
            'exported_at' => now()->toIso8601String(),
            'profile' => $user->only([
                'id', 'name', 'username', 'email', 'phone', 'timezone', 'locale', 'notification_preferences',
                'email_verified_at', 'consent_accepted_at', 'onboarding_completed_at', 'credit_balance_idr', 'created_at',
            ]),
            'addresses' => $user->addresses()->get(),
            'shipments' => OpsCargoBooking::where('shipper_id', $user->id)->get([
                'tracking_number', 'cargo_status', 'service_tier', 'origin_hub_id', 'destination_hub_id',
                'origin_address', 'destination_address', 'created_at',
            ]),
            'invoices' => $user->invoices()->get([
                'invoice_number', 'payment_status', 'total_invoice_amount', 'promo_discount_idr',
                'credit_used_idr', 'refunded_amount', 'currency', 'created_at',
            ]),
            'credit_history' => CustomerCreditLedger::where('user_id', $user->id)->get([
                'entry_type', 'amount_idr', 'balance_after_idr', 'description', 'created_at',
            ]),
        ];
    }

    public function anonymize(User $user): array
    {
        return DB::transaction(function () use ($user): array {
            $shipments = OpsCargoBooking::where('shipper_id', $user->id);
            // Refund and claim writers lock the booking before touching the customer or refund state.
            $bookings = (clone $shipments)->orderBy('id')->lockForUpdate()->get(['id', 'cargo_status']);
            $locked = User::lockForUpdate()->findOrFail($user->id);
            abort_unless($locked->isRetail(), 403);
            if ($locked->anonymized_at) {
                return [];
            }
            abort_unless($locked->isActive(), 403);

            $active = $bookings->contains(fn (OpsCargoBooking $booking) => ! in_array($booking->cargo_status, [
                OpsCargoBooking::STATUS_DELIVERED, OpsCargoBooking::STATUS_FAILED, OpsCargoBooking::STATUS_CANCELLED,
            ], true));
            $outstanding = $locked->invoices()->whereIn('payment_status', [
                AdmInvoice::STATUS_UNPAID, AdmInvoice::STATUS_PARTIALLY_PAID, AdmInvoice::STATUS_OVERDUE, 'PENDING',
            ])->exists();

            if ($active || $outstanding) {
                throw ValidationException::withMessages([
                    'anonymize' => __('Resolve active shipments and outstanding invoices before closing your account.'),
                ]);
            }

            $bookingIds = $bookings->modelKeys();
            $pendingRefund = AdmEscrowLedger::awaitingRefundTransfer()->whereIn('cargo_booking_id', $bookingIds)->exists();
            $pendingReview = OpsIncidentEscalation::whereIn('cargo_booking_id', $bookingIds)
                ->whereIn('approval_status', OpsIncidentEscalation::PENDING_STATUSES)->exists();
            if ($pendingRefund || $pendingReview) {
                throw ValidationException::withMessages([
                    'anonymize' => __('Wait for pending refund transfers and incident reviews to be resolved before closing your account.'),
                ]);
            }

            $balance = $locked->credit_balance_idr;
            if ($balance > 0) {
                $debit = CustomerCreditLedger::create([
                    'user_id' => $locked->id,
                    'entry_type' => 'ADMIN_ADJUSTMENT',
                    'amount_idr' => '-'.$balance,
                    'balance_after_idr' => '0.00',
                    'description' => 'Account closure transfer to corporate credit ledger',
                ]);
                AdmCorporateCreditLedger::create([
                    'user_id' => $locked->id,
                    'wallet_debit_id' => $debit->id,
                    'amount_idr' => $balance,
                ]);
                $locked->credit_balance_idr = '0.00';
            }

            $locked->forceFill([
                'name' => 'Former FastCargo Customer', 'email' => $locked->id.'@removed.invalid',
                'username' => null, 'phone' => null, 'password' => Str::random(64), 'remember_token' => null,
                'nik' => null, 'ktp_file_url' => null, 'ktp_verified_at' => null,
                'email_verified_at' => null, 'notification_preferences' => null,
                'anonymized_at' => now(), 'status' => 'INACTIVE',
            ])->save();
            $locked->addresses()->delete();
            $locked->notifications()->delete();
            $shipments->update([
                'origin_address' => null, 'origin_lat' => null, 'origin_lng' => null,
                'destination_address' => null, 'destination_lat' => null, 'destination_lng' => null,
                'recipient_email' => null, 'recipient_phone' => null, 'delivery_slot_notes' => null,
                'delivery_preference_sent_at' => null,
            ]);
            DB::table('ai_chat_messages')->where('user_id', $locked->id)->delete();
            if (config('session.driver') !== 'database') {
                return [];
            }

            $sessions = DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $locked->id);
            $ids = $sessions->pluck('id')->all();
            $sessions->delete();

            return $ids;
        }, 3);
    }
}
