<?php

namespace Tests\Feature;

use App\Events\FleetLocationUpdated;
use App\Modules\Customer\Livewire\BookingWizard;
use App\Modules\Operator\Services\LegExecutionService;
use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\AdmLegPayout;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsFleetTelemetry;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\EscrowSettlementService;
use App\Modules\Shared\Services\RoutingEngineService;
use App\Modules\Shared\Services\WebsocketHttpBroadcaster;
use Database\Seeders\PortSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class HubSpokeRegressionVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureTestMerchant();
    }

    public function test_same_hub_last_mile_handover_releases_final_escrow_and_78_percent_leg_payouts(): void
    {
        Queue::fake();
        $this->seed(PortSeeder::class);

        $customer = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'SameHub Shipper',
            'email' => 'samehub-shipper@example.test',
            'password' => bcrypt('SecretPass123!'),
            'user_type' => 'RETAIL_CUSTOMER',
            'status' => 'ACTIVE',
        ]);

        $opUser = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Jakarta Operator',
            'email' => 'op-jkt-reg@example.test',
            'password' => bcrypt('SecretPass123!'),
            'user_type' => 'OPERATOR_USER',
            'status' => 'ACTIVE',
        ]);

        $operator = OpsOperatorProfile::create([
            'id' => (string) Str::uuid(),
            'user_id' => $opUser->id,
            'employee_id' => 'EMP-REG-001',
            'scope_level' => 'HUB_OPERATOR',
            'country_code' => 'ID',
            'assigned_hub_id' => 'IDJKT',
            'is_on_duty' => true,
        ]);

        $booking = OpsCargoBooking::create([
            'id' => (string) Str::uuid(),
            'tracking_number' => 'FC-SAMEHUB-001',
            'shipper_id' => $customer->id,
            'route_id' => null,
            'booking_type' => 'RETAIL_LCL',
            'service_tier' => 'REGULAR',
            'origin_hub_id' => 'IDJKT',
            'origin_lat' => -6.1754,
            'origin_lng' => 106.8272,
            'destination_hub_id' => 'IDJKT',
            'destination_lat' => -6.2088,
            'destination_lng' => 106.8456,
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 50,
            'total_volume_cbm' => 0.5,
            'declared_goods_value' => 10000000,
            'cargo_status' => OpsCargoBooking::STATUS_BOOKED,
        ]);

        $invoice = AdmInvoice::create([
            'id' => (string) Str::uuid(),
            'invoice_number' => 'INV-SAMEHUB-001',
            'user_id' => $customer->id,
            'cargo_booking_id' => $booking->id,
            'total_invoice_amount' => 1000000,
            'currency' => 'IDR',
            'due_date' => now()->addDays(3)->toDateString(),
            'payment_status' => AdmInvoice::STATUS_PAID_SETTLED,
            'paid_at' => now(),
        ]);

        app(EscrowSettlementService::class)->fundEscrowFromPaidInvoice($invoice);

        $firstMile = OpsShipmentLeg::create([
            'id' => (string) Str::uuid(),
            'cargo_booking_id' => $booking->id,
            'sequence_order' => 1,
            'leg_type' => OpsShipmentLeg::TYPE_FIRST_MILE,
            'from_hub_id' => null,
            'to_hub_id' => 'IDJKT',
            'transport_mode' => OpsShipmentLeg::MODE_TRUCK,
            'leg_fee_idr' => 200000,
            'status' => OpsShipmentLeg::STATUS_PENDING,
        ]);

        $lastMile = OpsShipmentLeg::create([
            'id' => (string) Str::uuid(),
            'cargo_booking_id' => $booking->id,
            'sequence_order' => 2,
            'leg_type' => OpsShipmentLeg::TYPE_LAST_MILE,
            'from_hub_id' => 'IDJKT',
            'to_hub_id' => null,
            'transport_mode' => OpsShipmentLeg::MODE_TRUCK,
            'leg_fee_idr' => 300000,
            'status' => OpsShipmentLeg::STATUS_PENDING,
        ]);

        $legService = app(LegExecutionService::class);
        $this->confirmTestPickup($booking, $opUser);
        $legService->dispatchLeg($firstMile, $operator);
        $legService->confirmHandover($firstMile->fresh(), $operator);

        $legService->dispatchLeg($lastMile, $operator);

        // LAST_MILE requires ePOD sign-off rather than direct hub handover
        $this->actingAs($operator->user, 'operator')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://operator.fastcargo.local/epod/{$booking->id}", [
                'recipient_name' => 'Jakarta Consignee',
                'recipient_phone' => '+628123456789',
                'latitude' => -6.2088,
                'longitude' => 106.8456,
                'signature_data' => $this->drawnSignatureDataUri(),
            ])
            ->assertRedirect()->assertSessionHasNoErrors();

        $booking->refresh();
        $ledger = AdmEscrowLedger::where('cargo_booking_id', $booking->id)->firstOrFail();

        $this->assertSame(OpsCargoBooking::STATUS_DELIVERED, $booking->cargo_status);
        $this->assertNotNull($ledger->milestone_1_released_at);
        $this->assertNotNull($ledger->milestone_3_released_at);
        $this->assertSame('FULLY_SETTLED', $ledger->escrow_status);

        $payoutTotal = (float) AdmLegPayout::where('cargo_booking_id', $booking->id)->sum('payout_amount_idr');
        $this->assertEqualsWithDelta(780000.0, $payoutTotal, 1.0);
    }

    public function test_dispatch_leg_rejects_duplicate_dispatch_on_active_leg(): void
    {
        Queue::fake();
        $this->seed(PortSeeder::class);

        $customer = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Dup Dispatch Shipper',
            'email' => 'dup-shipper@example.test',
            'password' => bcrypt('SecretPass123!'),
            'user_type' => 'RETAIL_CUSTOMER',
            'status' => 'ACTIVE',
        ]);

        $opUser = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Dup Dispatch Operator',
            'email' => 'dup-op@example.test',
            'password' => bcrypt('SecretPass123!'),
            'user_type' => 'OPERATOR_USER',
            'status' => 'ACTIVE',
        ]);

        $operator = OpsOperatorProfile::create([
            'id' => (string) Str::uuid(),
            'user_id' => $opUser->id,
            'employee_id' => 'EMP-REG-002',
            'scope_level' => 'HUB_OPERATOR',
            'country_code' => 'ID',
            'assigned_hub_id' => 'IDJKT',
            'is_on_duty' => true,
        ]);

        $booking = OpsCargoBooking::create([
            'id' => (string) Str::uuid(),
            'tracking_number' => 'FC-DUP-001',
            'shipper_id' => $customer->id,
            'origin_hub_id' => 'IDJKT',
            'destination_hub_id' => 'IDJKT',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 20,
            'total_volume_cbm' => 0.2,
            'declared_goods_value' => 1000000,
            'cargo_status' => OpsCargoBooking::STATUS_BOOKED,
        ]);

        AdmInvoice::create([
            'id' => (string) Str::uuid(),
            'invoice_number' => 'INV-DUP-001',
            'user_id' => $customer->id,
            'cargo_booking_id' => $booking->id,
            'total_invoice_amount' => 500000,
            'currency' => 'IDR',
            'due_date' => now()->addDays(3)->toDateString(),
            'payment_status' => AdmInvoice::STATUS_PAID_SETTLED,
            'paid_at' => now(),
        ]);

        $leg = OpsShipmentLeg::create([
            'id' => (string) Str::uuid(),
            'cargo_booking_id' => $booking->id,
            'sequence_order' => 1,
            'leg_type' => OpsShipmentLeg::TYPE_FIRST_MILE,
            'from_hub_id' => null,
            'to_hub_id' => 'IDJKT',
            'transport_mode' => OpsShipmentLeg::MODE_TRUCK,
            'leg_fee_idr' => 100000,
            'status' => OpsShipmentLeg::STATUS_PENDING,
        ]);

        $legService = app(LegExecutionService::class);
        $this->confirmTestPickup($booking, $opUser);
        $legService->dispatchLeg($leg, $operator);

        $this->expectException(ValidationException::class);
        $legService->dispatchLeg($leg->fresh(), $operator);
    }

    public function test_routing_engine_produces_contiguous_chain_for_shared_gateway_and_3_tier_feeders(): void
    {
        $this->seed(PortSeeder::class);

        foreach (['ID', 'SG'] as $idx => $cc) {
            $onUser = User::create([
                'id' => (string) Str::uuid(),
                'name' => "ON {$cc}",
                'email' => "on-{$cc}-routing@example.test",
                'password' => bcrypt('SecretPass123!'),
                'user_type' => 'OPERATOR_INTERNAL',
                'status' => 'ACTIVE',
            ]);
            OpsOperatorProfile::create([
                'id' => (string) Str::uuid(),
                'user_id' => $onUser->id,
                'employee_id' => "EMP-ON-{$idx}",
                'scope_level' => 'COUNTRY_OPERATOR',
                'country_code' => $cc,
                'assigned_hub_id' => null,
                'is_on_duty' => true,
            ]);
        }

        $engine = app(RoutingEngineService::class);

        $apjog = Port::findOrFail('APJOG');
        $whsby = Port::findOrFail('WHSBY');
        $sgsin = Port::findOrFail('SGSIN');

        $domestic = $engine->planRoute($apjog, $whsby, 'REGULAR', 'GENERAL_CARGO', 100, 1.0, 5.0, 5.0, 5000000);
        $legs = $domestic['legs'];
        $this->assertGreaterThanOrEqual(3, count($legs));
        $this->assertSame('TRUCK', $domestic['linehaul_mode']);
        $this->assertSame('FIRST_MILE', $legs[0]['leg_type']);
        $this->assertSame('APJOG', $legs[0]['to_hub_id']);
        $this->assertSame('LAST_MILE', $legs[count($legs) - 1]['leg_type']);
        $this->assertSame('WHSBY', $legs[count($legs) - 1]['from_hub_id']);

        for ($i = 1; $i < count($legs); $i++) {
            $this->assertSame($legs[$i - 1]['to_hub_id'], $legs[$i]['from_hub_id'], "Discontinuity at leg index {$i}");
        }

        $intl = $engine->planRoute($whsby, $sgsin, 'REGULAR', 'GENERAL_CARGO', 100, 1.0, 5.0, 5.0, 5000000);
        $intlLegs = $intl['legs'];
        $this->assertSame('LHSUB', $intlLegs[1]['to_hub_id']);
        $this->assertSame('IDSUB', $intlLegs[2]['to_hub_id']);
        for ($i = 1; $i < count($intlLegs); $i++) {
            $this->assertSame($intlLegs[$i - 1]['to_hub_id'], $intlLegs[$i]['from_hub_id'], "Discontinuity at intl leg index {$i}");
        }
    }

    public function test_wizard_accepts_same_hub_distinct_pins_without_geocode_text_and_views_render(): void
    {
        Queue::fake();
        Http::fake();
        $this->seed(PortSeeder::class);
        DB::table('hs_codes')->insert([
            'code' => '8471.30',
            'description' => 'Portable Automatic Data Processing Machines',
            'category' => 'Electronics',
            'is_dangerous' => false,
            'requires_special_handling' => false,
        ]);

        foreach (['ID', 'SG'] as $idx => $cc) {
            $onUser = User::create([
                'id' => (string) Str::uuid(),
                'name' => "ON Wizard {$cc}",
                'email' => "on-{$cc}-wiz@example.test",
                'password' => bcrypt('SecretPass123!'),
                'user_type' => 'OPERATOR_INTERNAL',
                'status' => 'ACTIVE',
            ]);
            OpsOperatorProfile::create([
                'id' => (string) Str::uuid(),
                'user_id' => $onUser->id,
                'employee_id' => "EMP-WIZ-{$idx}",
                'scope_level' => 'COUNTRY_OPERATOR',
                'country_code' => $cc,
                'assigned_hub_id' => null,
                'is_on_duty' => true,
            ]);
        }

        $customer = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Pin Shipper',
            'email' => 'pin-shipper@example.test',
            'email_verified_at' => now(),
            'password' => bcrypt('SecretPass123!'),
            'user_type' => 'RETAIL_CUSTOMER',
            'status' => 'ACTIVE',
        ]);

        Livewire::actingAs($customer, 'customer')
            ->test(BookingWizard::class)
            ->call('setOriginCoordinates', -6.1754, 106.8272, '')
            ->call('setDestinationCoordinates', -6.2088, 106.8456, '')
            ->set('serviceTier', 'REGULAR')
            ->call('nextStep')
            ->assertSet('currentStep', 2)
            ->set('cargoType', 'GENERAL_CARGO')
            ->set('hsCode', '8471.30')
            ->set('declaredValue', 10000000)
            ->set('items', [[
                'item_name' => 'Office Hardware',
                'package_type' => 'CARTON',
                'quantity' => 1,
                'weight_kg' => 15,
                'length_cm' => 40,
                'width_cm' => 30,
                'height_cm' => 20,
                'volume_cbm' => 0.024,
                'is_dangerous_good' => false,
            ]])
            ->call('proceedToPayment')
            ->assertSet('currentStep', 3)
            ->assertHasNoErrors();

        $booking = OpsCargoBooking::where('shipper_id', $customer->id)->firstOrFail();
        $invoice = AdmInvoice::where('cargo_booking_id', $booking->id)->firstOrFail();

        $this->assertNull($booking->route_id);
        $this->assertSame('IDJKT', $booking->origin_hub_id);
        $this->assertSame('IDJKT', $booking->destination_hub_id);

        $this->actingAs($customer, 'customer')
            ->get(route('customer.bookings.show', $booking->id))
            ->assertOk()
            ->assertSee('Jakarta - Indonesia')
            ->assertSee('Multi-Leg Routing Chain');

        $this->actingAs($customer, 'customer')
            ->get(route('customer.invoices.show', $invoice->id))
            ->assertOk()
            ->assertSee($booking->tracking_number)
            ->assertSee('Jakarta - Indonesia');

        $telemetry = new OpsFleetTelemetry([
            'tracking_number' => $booking->tracking_number,
            'latitude' => -6.18,
            'longitude' => 106.83,
            'speed_knots' => 35.0,
            'recorded_at' => now(),
        ]);

        $event = new FleetLocationUpdated($telemetry, [
            'cargo_booking_id' => $booking->id,
            'leg_id' => (string) $booking->shipmentLegs()->first()->id,
            'leg_type' => OpsShipmentLeg::TYPE_FIRST_MILE,
            'transport_mode' => OpsShipmentLeg::MODE_TRUCK,
            'carrier_name' => 'FastCargo TRUCK',
        ]);

        $payload = $event->broadcastWith();
        $this->assertSame($booking->id, $payload['cargo_booking_id']);
        $this->assertSame(OpsShipmentLeg::TYPE_FIRST_MILE, $payload['leg_type']);
        $this->assertSame(OpsShipmentLeg::MODE_TRUCK, $payload['transport_mode']);
    }

    public function test_websocket_http_broadcaster_signs_and_posts_pusher_event_payload(): void
    {
        Http::fake([
            'http://soketi:6001/*' => Http::response('{}', 200),
        ]);

        $broadcaster = new WebsocketHttpBroadcaster([
            'key' => 'fc-key',
            'secret' => 'fc-secret',
            'app_id' => 'fc-app',
            'options' => [
                'scheme' => 'http',
                'host' => 'soketi',
                'port' => '6001',
            ],
        ]);

        $broadcaster->broadcast(['cargo-fleet-telemetry'], 'fleet.location.updated', [
            'tracking_number' => 'FC-TEST-99',
            'latitude' => -6.18,
            'longitude' => 106.83,
        ]);

        Http::assertSent(function ($request) {
            $url = $request->url();
            $body = json_decode($request->body(), true);

            return str_contains($url, '/apps/fc-app/events')
                && str_contains($url, 'auth_key=fc-key')
                && str_contains($url, 'auth_signature=')
                && ($body['name'] ?? null) === 'fleet.location.updated'
                && ($body['channels'] ?? []) === ['cargo-fleet-telemetry'];
        });
    }
}
