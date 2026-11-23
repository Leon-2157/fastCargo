<?php

namespace Tests\Feature;

use App\Jobs\DispatchLegTelemetryJob;
use App\Modules\Admin\Services\AdminMapService;
use App\Modules\Customer\Services\CustomerMapService;
use App\Modules\Operator\Services\LegExecutionService;
use App\Modules\Operator\Services\OperatorMapService;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\EmvcoQrisService;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use App\Modules\Shared\Services\RoutingEngineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class Stage2RouteGeometryAndCliPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_route_geometry_resolves_osrm_fallback_sea_lanes_and_geodesic_air_arc(): void
    {
        Http::fake(['*' => Http::response([], 503)]);

        $geom = app(RouteGeometryService::class);

        $truck = $geom->resolveSegment('TRUCK', 5.5483, 95.3238, 3.7940, 98.6872);
        $this->assertSame('FALLBACK', $truck['provider']);
        $this->assertGreaterThan(5, count($truck['coordinates']));

        $sea = $geom->resolveSegment('SEA', 3.7940, 98.6872, 13.0804, 100.8812);
        $this->assertSame('MARITIME_CATALOG', $sea['provider']);
        $this->assertGreaterThan(15, count($sea['coordinates']));

        $air = $geom->resolveSegment('AIR', 3.6422, 98.8853, 13.6900, 100.7501);
        $this->assertSame('GEODESIC_ARC', $air['provider']);
        $this->assertCount(48, $air['coordinates']);

        $engine = app(RoutingEngineService::class);
        $btj = Port::findOrFail('IDBTJ');
        $bkk = Port::findOrFail('LHBGK');
        $reg = $engine->planRoute($btj, $bkk, 'REGULAR', 'GENERAL_CARGO', 50, 0.5);
        $exp = $engine->planRoute($btj, $bkk, 'EXPRESS', 'GENERAL_CARGO', 50, 0.5);
        $this->assertContains('SEA', array_column($reg['legs'], 'transport_mode'));
        $this->assertContains('AIR', array_column($exp['legs'], 'transport_mode'));
    }

    public function test_telemetry_durations_strict_manual_handover_and_3_role_detail_levels(): void
    {
        Queue::fake();
        $this->assertSame(['AIR' => 5000, 'TRUCK' => 7500, 'SEA' => 10000], config('telemetry.mode_duration_ms'));

        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $jktOp = User::where('email', 'operator@fastcargo.com')->firstOrFail();
        $idOn = OpsOperatorProfile::where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)->where('country_code', 'ID')->firstOrFail();

        $plan = app(RoutingEngineService::class)->planRoute(Port::findOrFail('IDJKT'), Port::findOrFail('THBKK'), 'REGULAR', 'GENERAL_CARGO', 80, 0.6);
        $booking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-STG2-MATRIX',
            'shipper_id' => $customer->id,
            'service_tier' => 'REGULAR',
            'origin_hub_id' => 'IDJKT',
            'destination_hub_id' => 'THBKK',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 80,
            'total_volume_cbm' => 0.6,
            'declared_goods_value' => 9000000,
            'cargo_status' => OpsCargoBooking::STATUS_BOOKED,
        ]);
        $legs = app(RoutingEngineService::class)->persistLegsForBooking($booking, $plan['legs']);
        AdmInvoice::create([
            'invoice_number' => 'INV-STG2-MAT',
            'user_id' => $customer->id,
            'cargo_booking_id' => $booking->id,
            'total_invoice_amount' => $plan['total_fee_idr'],
            'currency' => 'IDR',
            'due_date' => now()->addDays(3)->toDateString(),
            'payment_status' => AdmInvoice::STATUS_PAID_SETTLED,
            'paid_at' => now(),
        ]);

        $leg1 = $legs->first();
        app(LegExecutionService::class)->dispatchLeg($leg1, $idOn);
        $this->assertSame(7500, $leg1->fresh()->telemetry_duration_ms);
        (new DispatchLegTelemetryJob($leg1->id, 6, 6))->handle();
        $this->assertSame(OpsShipmentLeg::STATUS_ARRIVED_HUB, $leg1->fresh()->status);
        $this->assertSame(OpsShipmentLeg::STATUS_ASSIGNED, $legs->get(1)->fresh()->status);

        $custPayload = app(CustomerMapService::class)->buildCustomerPayload($customer, $booking->id);
        $opPayload = app(OperatorMapService::class)->buildHubOperatorPayload($jktOp, $booking->id);
        $admPayload = app(AdminMapService::class)->buildRoutesCargoPayload($booking->id);

        $this->assertSame('detailed', $custPayload['detail_level']);
        $this->assertSame('hub_straight', $opPayload['detail_level']);
        $this->assertSame('detailed', $opPayload['focused_booking']['detail_level']);
        $this->assertSame('origin_dest_straight', $admPayload['detail_level']);
        $this->assertSame('hub_straight', $admPayload['focused_booking']['detail_level']);
    }

    public function test_cli_pay1rp_and_pay_success_preserve_invoice_and_validate_crc16(): void
    {
        Queue::fake();
        $customer = User::where('email', 'customer@example.com')->firstOrFail();

        $booking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-CLI-1RP',
            'shipper_id' => $customer->id,
            'service_tier' => 'REGULAR',
            'origin_hub_id' => 'IDJKT',
            'destination_hub_id' => 'SGSIN',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 40,
            'total_volume_cbm' => 0.3,
            'declared_goods_value' => 4000000,
            'cargo_status' => OpsCargoBooking::STATUS_BOOKED,
        ]);
        $invoice = AdmInvoice::create([
            'invoice_number' => 'INV-CLI-1RP',
            'user_id' => $customer->id,
            'cargo_booking_id' => $booking->id,
            'total_invoice_amount' => 4500000.00,
            'currency' => 'IDR',
            'due_date' => now()->addDays(2)->toDateString(),
            'payment_status' => AdmInvoice::STATUS_UNPAID,
        ]);

        app(PayGPaymentGatewayService::class)->resolveOrGenerateCheckout($invoice, $customer);

        Artisan::call('cli:pay1rp', ['code' => 'RPN-CLI-1RP']);
        $tx = PaymentTransaction::where('invoice_id', $invoice->id)->firstOrFail();
        $this->assertSame('1.00', (string) $tx->payable_override_amount);
        $this->assertSame('4500000.00', (string) $invoice->fresh()->total_invoice_amount);

        $qrString = (string) ($tx->raw_gateway_payload['qr_string'] ?? '');
        $meta = app(EmvcoQrisService::class)->parseEmvcoMetadata($qrString);
        $this->assertTrue($meta['valid']);
        $this->assertTrue($meta['crc_valid']);
        $this->assertSame('1', $meta['amount']);

        $this->actingAs($customer, 'customer')
            ->withSession(['customer_two_factor_verified' => true])
            ->getJson("http://customer.fastcargo.local/invoices/{$invoice->id}/status")
            ->assertStatus(200)
            ->assertJsonPath('payable_amount', 1)
            ->assertJsonPath('is_paid', false);

        Artisan::call('cli:pay-success', ['code' => 'INV-CLI-1RP']);
        $this->assertSame(AdmInvoice::STATUS_PAID_SETTLED, $invoice->fresh()->payment_status);
        $this->assertSame(PaymentTransaction::STATUS_SETTLEMENT, $tx->fresh()->payment_status);
    }
}
