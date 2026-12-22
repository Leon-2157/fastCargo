<?php

namespace Tests\Support;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\RoutingEngineService;

trait CreatesPaidBookingWithLegs
{
    /**
     * @return array{0: OpsCargoBooking, 1: AdmInvoice, 2: User}
     */
    private function createPaidBookingWithLegs(string $tracking, string $invoiceNo): array
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $plan = app(RoutingEngineService::class)->planRoute(Port::findOrFail('IDJKT'), Port::findOrFail('SGSIN'), 'REGULAR', 'GENERAL_CARGO', 50, 0.4);
        $booking = OpsCargoBooking::create([
            'tracking_number' => $tracking,
            'shipper_id' => $customer->id,
            'service_tier' => 'REGULAR',
            'origin_hub_id' => 'IDJKT',
            'destination_hub_id' => 'SGSIN',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 50,
            'total_volume_cbm' => 0.4,
            'declared_goods_value' => 5000000,
            'cargo_status' => OpsCargoBooking::STATUS_BOOKED,
        ]);
        app(RoutingEngineService::class)->persistLegsForBooking($booking, $plan['legs']);
        $invoice = AdmInvoice::create([
            'invoice_number' => $invoiceNo,
            'user_id' => $customer->id,
            'cargo_booking_id' => $booking->id,
            'total_invoice_amount' => $plan['total_fee_idr'],
            'currency' => 'IDR',
            'currency_code' => 'IDR',
            'exchange_rate_snapshot' => 1.0,
            'due_date' => now()->addDays(3)->toDateString(),
            'payment_status' => AdmInvoice::STATUS_PAID_SETTLED,
            'paid_at' => now(),
        ]);

        return [$booking, $invoice, $customer];
    }
}
