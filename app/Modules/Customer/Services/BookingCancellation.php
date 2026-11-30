<?php

namespace App\Modules\Customer\Services;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\PromoCheckoutService;
use Illuminate\Support\Facades\DB;

class BookingCancellation
{
    public function cancel(User $user, string $id): ?string
    {
        return DB::transaction(function () use ($user, $id): ?string {
            $booking = OpsCargoBooking::where('shipper_id', $user->id)
                ->with('invoices')
                ->where('id', $id)
                ->firstOrFail();

            $invoices = $booking->invoices()->lockForUpdate()->get();
            $booking = OpsCargoBooking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($invoices->contains('payment_status', 'PAID_SETTLED')) {
                return __('Paid consignments cannot be cancelled directly.');
            }

            if (! in_array($booking->cargo_status, ['DRAFT', 'BOOKED'], true) || $booking->hasPickupOrLegacyProgress()) {
                return __('Booking cannot be cancelled once cargo processing or dispatch has begun.');
            }

            foreach ($invoices->whereIn('payment_status', ['UNPAID', 'PENDING', 'OVERDUE', 'PARTIALLY_PAID']) as $invoice) {
                app(PromoCheckoutService::class)->release($invoice);
                $invoice->update(['payment_status' => 'CANCELLED']);
                $invoice->paymentTransactions()->where('payment_status', 'PENDING')->update(['payment_status' => 'EXPIRED']);
            }

            $booking->shipmentLegs()
                ->whereNotIn('status', [
                    OpsShipmentLeg::STATUS_COMPLETED,
                    OpsShipmentLeg::STATUS_FAILED,
                    OpsShipmentLeg::STATUS_CANCELLED,
                ])
                ->update(['status' => OpsShipmentLeg::STATUS_CANCELLED]);

            $booking->update([
                'cargo_status' => 'CANCELLED',
            ]);

            OpsTrackingEvent::create([
                'cargo_booking_id' => $booking->id,
                'event_type' => 'booking_cancelled',
                'source' => 'customer_portal',
                'actor_role' => 'customer',
                'actor_user_id' => $user->id,
                'event_name' => 'Consignment Cancelled by Shipper',
                'current_status' => 'CANCELLED',
                'event_timestamp' => now(),
            ]);

            return null;
        }, 3);
    }
}
