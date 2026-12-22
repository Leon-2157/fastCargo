<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\PaymentTransaction;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class UnpaidBookingExpirationService
{
    public const EXPIRY_HOURS = 24;

    public function paymentDeadline(AdmInvoice $invoice): ?CarbonInterface
    {
        if ($invoice->payment_status !== AdmInvoice::STATUS_UNPAID || $invoice->awaiting_customs_review) {
            return null;
        }

        return ($invoice->payment_window_started_at ?? $invoice->created_at)?->copy()->addHours(self::EXPIRY_HOURS);
    }

    public function isExpired(AdmInvoice $invoice): bool
    {
        return $this->paymentDeadline($invoice)?->lte(now()) === true;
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
            $invoiceQuery = AdmInvoice::whereKey($invoice->id);
            $bookingId = (clone $invoiceQuery)->value('cargo_booking_id');
            $booking = $bookingId ? OpsCargoBooking::lockForUpdate()->find($bookingId) : null;
            $lockedInvoice = $invoiceQuery->lockForUpdate()->first();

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
            ->where('awaiting_customs_review', false)
            ->where(fn (Builder $query) => $query->where('payment_window_started_at', '<=', $cutoff)
                ->orWhere(fn (Builder $legacy) => $legacy->whereNull('payment_window_started_at')->where('created_at', '<=', $cutoff)))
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
