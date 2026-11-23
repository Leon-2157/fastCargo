<?php

namespace App\Modules\Customer\Services;

use App\Modules\Operator\Services\OperatorAssignmentService;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\ComplianceScreeningService;
use App\Modules\Shared\Services\ExchangeRateService;
use App\Modules\Shared\Services\RoutingEngineService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BookingOrderService
{
    public function __construct(
        private RoutingEngineService $routing,
        private OperatorAssignmentService $assignment,
        private ExchangeRateService $rates,
        private ComplianceScreeningService $compliance,
    ) {}

    public function create(User $user, Port $from, Port $to, array $plan, array $cargo, array $items, int $transitDays = 2): array
    {
        return DB::transaction(function () use ($user, $from, $to, $plan, $cargo, $items, $transitDays): array {
            $this->compliance->assertAllowed($this->compliance->screen(
                $cargo['hs_code'], array_column($items, 'item_name'), array_column($plan['legs'], 'transport_mode'), $to->country_code,
            ));
            $route = $from->id !== $to->id ? $this->findRoute($from, $to, $plan, $transitDays) : null;
            $booking = OpsCargoBooking::create([
                ...$cargo,
                'tracking_number' => 'RPN-'.date('Ymd').'-'.Str::upper(Str::random(4)),
                'shipper_id' => $user->id,
                'route_id' => $route?->id,
                'booking_type' => 'RETAIL_LCL',
                'service_tier' => $plan['service_tier'],
                'origin_hub_id' => $from->id,
                'destination_hub_id' => $to->id,
                'cargo_status' => 'BOOKED',
                'customs_channel' => 'GREEN_CHANNEL',
                'assigned_operator_id' => $this->assignment->resolveAssigneeForHub($from->id)?->id,
            ]);
            $this->routing->persistLegsForBooking($booking, $plan['legs']);
            $booking->items()->createMany($items);
            OpsTrackingEvent::create([
                'cargo_booking_id' => $booking->id,
                'event_name' => "Consignment Booked ({$plan['service_tier']}, ".count($plan['legs']).' legs planned)',
                'current_status' => 'BOOKED',
                'latitude' => (float) $from->latitude,
                'longitude' => (float) $from->longitude,
                'event_timestamp' => now(),
            ]);
            $displayCurrency = $this->rates->activeCurrency();
            $snapshot = $this->rates->convertFromIdr((float) $plan['total_fee_idr'], $displayCurrency);
            $invoice = AdmInvoice::create([
                'invoice_number' => 'INV-'.date('Ymd').'-'.Str::upper(Str::random(4)),
                'user_id' => $user->id,
                'cargo_booking_id' => $booking->id,
                'total_invoice_amount' => $plan['total_fee_idr'],
                'display_amount' => $snapshot['amount'],
                'currency' => 'IDR',
                'currency_code' => $displayCurrency,
                'exchange_rate_locked' => 1,
                'exchange_rate_snapshot' => $snapshot['rate_to_idr'],
                'due_date' => now()->addDays(7)->toDateString(),
                'payment_status' => AdmInvoice::STATUS_UNPAID,
            ]);

            return [$booking, $invoice];
        });
    }

    private function findRoute(Port $from, Port $to, array $plan, int $transitDays): Route
    {
        return Route::firstOrCreate([
            'origin_port_id' => $from->id, 'destination_port_id' => $to->id,
            'transport_mode' => $plan['linehaul_mode'] === 'TRUCK' ? 'LAND' : $plan['linehaul_mode'],
        ], ['transit_days' => $transitDays, 'base_rate_idr' => $plan['base_freight_idr'], 'is_active' => true]);
    }
}
