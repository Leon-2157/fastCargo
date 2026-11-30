<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\PaymentTransaction;
use Illuminate\Support\Facades\DB;

class UnpaidBookingExpirationService
{
    public const EXPIRY_HOURS = 24;

    public function isExpired(AdmInvoice $invoice): bool
    {
        if ($invoice->payment_status !== AdmInvoice::STATUS_UNPAID) {
            return false;
        }

        return $invoice->created_at !== null
            && $invoice->created_at->lte(now()->subHours(self::EXPIRY_HOURS));
    }

    public function cancelIfExpired(AdmInvoice $invoice): bool
    {
        if ($invoice->payment_status === AdmInvoice::STATUS_CANCELLED) {
            return true;
        }

        if (! $this->isExpired($invoice) && ! $invoice->promo_code && (float) $invoice->credit_used_idr <= 0) {
            return false;
        }

        return DB::transaction(function () use ($invoice): bool {
            $lockedInvoice = AdmInvoice::whereKey($invoice->id)
                ->with(['booking', 'paymentTransactions'])
                ->lockForUpdate()
                ->first();

            if (! $lockedInvoice) {
                return true;
            }

            if ($lockedInvoice->payment_status === AdmInvoice::STATUS_PAID_SETTLED) {
                return false;
            }

            if ($lockedInvoice->payment_status === AdmInvoice::STATUS_CANCELLED) {
                return true;
            }

            if (! $this->isExpired($lockedInvoice)) {
                return false;
            }

            app(PromoCheckoutService::class)->release($lockedInvoice);
            $lockedInvoice->update([
                'payment_status' => AdmInvoice::STATUS_CANCELLED,
            ]);

            PaymentTransaction::where('invoice_id', $lockedInvoice->id)
                ->where('payment_status', PaymentTransaction::STATUS_PENDING)
                ->update(['payment_status' => PaymentTransaction::STATUS_EXPIRED]);

            $booking = $lockedInvoice->booking;
            if ($booking) {
                if ($booking->cargo_status !== OpsCargoBooking::STATUS_DELIVERED) {
                    $booking->shipmentLegs()
                        ->whereNotIn('status', [
                            OpsShipmentLeg::STATUS_COMPLETED,
                            OpsShipmentLeg::STATUS_FAILED,
                            OpsShipmentLeg::STATUS_CANCELLED,
                        ])
                        ->update(['status' => OpsShipmentLeg::STATUS_CANCELLED]);
                }

                if (! in_array($booking->cargo_status, [OpsCargoBooking::STATUS_DELIVERED, OpsCargoBooking::STATUS_CANCELLED], true)) {
                    $booking->update([
                        'cargo_status' => OpsCargoBooking::STATUS_CANCELLED,
                    ]);

                    OpsTrackingEvent::create([
                        'cargo_booking_id' => $booking->id,
                        'event_type' => 'booking_expired',
                        'source' => 'system',
                        'actor_role' => 'system',
                        'event_name' => __('Booking auto-cancelled after 24-hour unpaid payment window expired'),
                        'current_status' => OpsCargoBooking::STATUS_CANCELLED,
                        'event_timestamp' => now(),
                    ]);
                }
            }

            $invoice->refresh();

            return true;
        });
    }

    public function cancelAllExpired(): int
    {
        $cutoff = now()->subHours(self::EXPIRY_HOURS);
        $cancelledCount = 0;

        AdmInvoice::query()
            ->where('payment_status', AdmInvoice::STATUS_UNPAID)
            ->where('created_at', '<=', $cutoff)
            ->chunkById(100, function ($invoices) use (&$cancelledCount): void {
                foreach ($invoices as $invoice) {
                    if ($this->cancelIfExpired($invoice)) {
                        $cancelledCount++;
                    }
                }
            });

        return $cancelledCount;
    }
}
