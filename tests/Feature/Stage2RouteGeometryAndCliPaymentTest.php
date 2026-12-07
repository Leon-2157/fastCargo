<?php

namespace Tests\Feature;

use App\Jobs\DispatchLegTelemetryJob;
use App\Modules\Admin\Services\AdminMapService;
use App\Modules\Customer\Services\CustomerMapService;
use App\Modules\Operator\Services\LegExecutionService;
use App\Modules\Operator\Services\OperatorMapService;
use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\EmvcoQrisService;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use App\Modules\Shared\Services\PayG\DiscardedQrisCheckouts;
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
        $this->configureTestMerchant();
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
        config(['telemetry.simulation_arrivals' => true]);
        Queue::fake();
        $this->assertSame(['AIR' => 800.0, 'TRUCK' => 60.0, 'SEA' => 32.0], config('telemetry.mode_speeds_kmh'));
        $this->assertSame(['TRUCK' => 350.0, 'SEA' => 300.0, 'AIR' => 150.0], config('telemetry.mode_acceleration'));

        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $jktOp = User::where('email', 'operator.id@fastcargo.com')->firstOrFail();
        $idOn = $jktOp->operatorProfile;

        $plan = app(RoutingEngineService::class)->planRoute(Port::findOrFail('IDJKT'), Port::findOrFail('THBKK'), 'REGULAR', 'GENERAL_CARGO', 80, 0.6);
        $booking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-STG2-MATRIX',
            'shipper_id' => $customer->id,
            'service_tier' => 'REGULAR',
            'origin_lat' => -6.2088,
            'origin_lng' => 106.8456,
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
        $leg1->update(['distance_km' => 250]);
        $this->confirmTestPickup($booking, $jktOp);
        app(LegExecutionService::class)->dispatchLeg($leg1, $idOn);
        $durationMs = (int) $leg1->fresh()->telemetry_duration_ms;
        $this->assertSame(42857, $durationMs);
        $leg1->fresh()->update(['telemetry_started_at' => now()->subMinute()]);
        (new DispatchLegTelemetryJob($leg1->id, 3, 3))->handle();
        $this->assertSame(OpsShipmentLeg::STATUS_ARRIVED_HUB, $leg1->fresh()->status);
        $this->assertSame(OpsShipmentLeg::STATUS_ASSIGNED, $legs->get(1)->fresh()->status);

        $custPayload = app(CustomerMapService::class)->buildCustomerPayload($customer, $booking->id);
        $opPayload = app(OperatorMapService::class)->buildCountryRoutesPayload($jktOp, $booking->id);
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
        $tx = $this->createQrisCheckout();
        $invoice = $tx->invoice;

        $this->assertSame(0, Artisan::call('cli:pay1rp '.$tx->transaction_ref));
        $tx->refresh();
        $amount = (int) $tx->payable_override_amount;
        $this->assertGreaterThanOrEqual(1, $amount);
        $this->assertLessThanOrEqual(999, $amount);
        $this->assertSame('4500000.00', (string) $invoice->fresh()->total_invoice_amount);

        $qrString = (string) ($tx->raw_gateway_payload['qr_string'] ?? '');
        $meta = app(EmvcoQrisService::class)->parseEmvcoMetadata($qrString);
        $this->assertTrue($meta['valid']);
        $this->assertTrue($meta['crc_valid']);
        $this->assertSame((string) $amount, $meta['amount']);

        $this->actingAs($invoice->user, 'customer')
            ->getJson("http://customer.fastcargo.local/invoices/{$invoice->id}/status")
            ->assertStatus(200)
            ->assertJsonPath('payable_amount', $amount)
            ->assertJsonPath('is_paid', false);

        $this->assertSame(0, Artisan::call('cli:pay1rp '.$tx->transaction_ref));
        $this->assertNotSame($amount, (int) $tx->fresh()->payable_override_amount);
        $this->assertContains($tx->transaction_ref, app(DiscardedQrisCheckouts::class)->referencesByAmount($amount));

        $newer = $tx->replicate()->forceFill([
            'transaction_ref' => 'QRIS-CLI-NEWER',
            'created_at' => $tx->created_at->copy()->addSecond(),
            'payable_override_amount' => null,
        ]);
        $newer->save();

        $this->assertSame(0, Artisan::call('cli:pay-success '.$tx->transaction_ref));
        $this->assertSame(AdmInvoice::STATUS_PAID_SETTLED, $invoice->fresh()->payment_status);
        $this->assertSame(PaymentTransaction::STATUS_SETTLEMENT, $tx->fresh()->payment_status);
        $this->assertSame(PaymentTransaction::STATUS_PENDING, $newer->fresh()->payment_status);
        $this->assertSame(0, Artisan::call('cli:pay-success '.$tx->transaction_ref));
        $this->assertDatabaseHas('adm_escrow_ledgers', [
            'cargo_booking_id' => $invoice->cargo_booking_id,
            'escrow_status' => AdmEscrowLedger::STATUS_HELD_IN_ESCROW,
        ]);
    }

    public function test_cli_payment_helpers_reject_unusable_references_without_changing_another_checkout(): void
    {
        Queue::fake();
        $active = $this->createQrisCheckout();
        $invoice = $active->invoice;
        $legacy = $active->replicate()->forceFill([
            'transaction_ref' => 'SGPAY-CLI-LEGACY',
            'payment_channel' => 'QRIS_DYNAMIC',
            'payment_status' => PaymentTransaction::STATUS_EXPIRED,
            'created_at' => $active->created_at->copy()->subSecond(),
        ]);
        $legacy->save();
        $stale = $active->replicate()->fill([
            'transaction_ref' => 'QRIS-CLI-STALE',
            'raw_gateway_payload' => array_replace($active->raw_gateway_payload, ['expires_at' => now()->subMinute()->toIso8601String()]),
        ]);
        $stale->save();
        $bankTransfer = $active->replicate()->fill([
            'transaction_ref' => 'BANK-CLI-TEST',
            'payment_channel' => 'BANK_WIRE_SETTLEMENT',
        ]);
        $bankTransfer->save();

        foreach ([$legacy->transaction_ref, $stale->transaction_ref, $bankTransfer->transaction_ref, 'QRIS-CLI-UNKNOWN', 'INV-CLI-1RP', 'RPN-CLI-1RP', $invoice->id] as $ref) {
            $this->assertSame(1, Artisan::call('cli:pay1rp '.$ref), $ref);
            $this->assertSame(1, Artisan::call('cli:pay-success '.$ref), $ref);
        }

        $this->assertSame(AdmInvoice::STATUS_UNPAID, $invoice->fresh()->payment_status);
        $this->assertSame(PaymentTransaction::STATUS_PENDING, $active->fresh()->payment_status);
        $this->assertNull($active->fresh()->payable_override_amount);
        $this->assertSame(4, $invoice->paymentTransactions()->count());

        $legacy->update(['payment_status' => PaymentTransaction::STATUS_PENDING]);
        $this->assertSame(0, Artisan::call('cli:pay1rp '.$legacy->transaction_ref));
        $this->assertGreaterThanOrEqual(1, (int) $legacy->fresh()->payable_override_amount);
        $this->assertLessThanOrEqual(999, (int) $legacy->fresh()->payable_override_amount);
        $this->assertNull($active->fresh()->payable_override_amount);
    }

    public function test_cli_pay1rp_excludes_reserved_amounts_and_fails_when_exhausted(): void
    {
        $tx = $this->createQrisCheckout();
        AuditLogService::record('PAYG_CHECKOUT_DISCARDED', 'PaymentTransaction', 'reserved-test', null, [
            'transaction_ref' => 'RESERVED-TEST',
            'amounts' => range(1, 998),
            'reserved_until' => now()->addHours(24)->timestamp,
        ], actorType: 'SYSTEM');
        $this->assertSame(0, Artisan::call('cli:pay1rp '.$tx->transaction_ref));
        $this->assertSame(999, (int) $tx->fresh()->payable_override_amount);
        $this->assertSame(1, Artisan::call('cli:pay1rp '.$tx->transaction_ref));
        $this->assertSame(999, (int) $tx->fresh()->payable_override_amount);
    }

    public function test_cli_payment_helpers_reject_pending_qr_after_the_invoice_deadline(): void
    {
        Queue::fake();
        $transaction = $this->createQrisCheckout();
        $invoice = $transaction->invoice;
        $invoice->forceFill(['created_at' => now()->subHours(24)])->save();

        $this->assertSame(1, Artisan::call('cli:pay1rp '.$transaction->transaction_ref));
        $this->assertSame(1, Artisan::call('cli:pay-success '.$transaction->transaction_ref));
        $this->assertSame(AdmInvoice::STATUS_UNPAID, $invoice->fresh()->payment_status);
        $this->assertSame(PaymentTransaction::STATUS_PENDING, $transaction->fresh()->payment_status);
        $this->assertNull($transaction->fresh()->payable_override_amount);
    }

    private function createQrisCheckout(): PaymentTransaction
    {
        Http::fake(['*' => Http::response([], 503)]);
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

        return $invoice->paymentTransactions()->sole();
    }
}
