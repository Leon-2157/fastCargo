<?php

namespace Tests\Feature;

use App\Modules\Shared\Models\Address;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class CockpitMapsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_admin_cockpit_renders_map_switches_and_valid_json_layers(): void
    {
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();

        // Create a user with an address city and another with no resolvable location.
        $surabayaUser = User::create([
            'name' => 'Surabaya Exporter',
            'email' => 'sby-exporter@example.com',
            'password' => Hash::make('password'),
            'user_type' => 'RETAIL_CUSTOMER',
            'status' => 'ACTIVE',
            'timezone' => null,
        ]);

        Address::create([
            'user_id' => $surabayaUser->id,
            'type' => 'warehouse',
            'country' => 'Indonesia',
            'country_code' => 'ID',
            'city' => 'Surabaya',
            'street' => 'Jl. Perak Timur 10',
        ]);

        User::create([
            'name' => 'Unmapped Account',
            'email' => 'unmapped-user@example.com',
            'password' => Hash::make('password'),
            'user_type' => 'RETAIL_CUSTOMER',
            'status' => 'ACTIVE',
            'timezone' => null,
        ]);

        $route = Route::firstOrFail();
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $idOperatorProfile = User::where('email', 'operator.id@fastcargo.com')->firstOrFail()->operatorProfile;

        $claimHoldBooking = $this->createPaidBooking($customer, $route, 'RPN-ADM-HOLD-001', OpsCargoBooking::STATUS_CLAIM_HOLD);

        $incidentBooking = $this->createPaidBooking($customer, $route, 'RPN-ADM-INC-001', OpsCargoBooking::STATUS_IN_TRANSIT);
        OpsIncidentEscalation::create([
            'id' => (string) Str::uuid(),
            'incident_ticket_no' => 'INC-MAP-001',
            'cargo_booking_id' => $incidentBooking->id,
            'reporter_operator_id' => $idOperatorProfile->id,
            'incident_type' => 'CARGO_DAMAGE',
            'requested_amount' => 500000,
            'approval_status' => OpsIncidentEscalation::STATUS_PENDING_REVIEW,
        ]);

        $failedLegBooking = $this->createPaidBooking($customer, $route, 'RPN-ADM-FAIL-001', OpsCargoBooking::STATUS_IN_TRANSIT);
        OpsShipmentLeg::create([
            'cargo_booking_id' => $failedLegBooking->id,
            'sequence_order' => 1,
            'leg_type' => OpsShipmentLeg::TYPE_FEEDER,
            'from_hub_id' => 'IDJKT',
            'to_hub_id' => 'SGSIN',
            'transport_mode' => OpsShipmentLeg::MODE_SEA,
            'leg_fee_idr' => 250000,
            'status' => OpsShipmentLeg::STATUS_FAILED,
        ]);

        $failedLegBooking->update(['cargo_status' => OpsCargoBooking::STATUS_FAILED]);
        foreach ([
            [$failedLegBooking, 'INC-MAP-002', 'PENDING'],
            [$incidentBooking, 'INC-MAP-003', OpsIncidentEscalation::STATUS_PENDING_REVIEW],
        ] as [$ticketBooking, $ticketNumber, $state]) {
            OpsIncidentEscalation::create([
                'incident_ticket_no' => $ticketNumber, 'cargo_booking_id' => $ticketBooking->id,
                'reporter_operator_id' => $idOperatorProfile->id, 'incident_type' => 'DAMAGE_CLAIM',
                'approval_status' => $state,
            ]);
        }

        $this->freezeTime();
        $hub = \App\Modules\Shared\Models\Port::findOrFail('IDJKT');
        $incidentBooking->trackingEvents()->create([
            'event_name' => 'Physical handover', 'event_type' => 'leg_handed_over',
            'source' => 'operator', 'current_status' => 'IN_TRANSIT', 'event_timestamp' => now()->subHour(),
            ...\App\Modules\Shared\Models\OpsTrackingEvent::hubLocation($hub),
        ]);
        $failedLegBooking->trackingEvents()->create([
            'event_name' => 'Arrival', 'event_type' => 'leg_arrived',
            'source' => 'operator', 'current_status' => 'IN_TRANSIT', 'event_timestamp' => now()->subHour(),
            ...\App\Modules\Shared\Models\OpsTrackingEvent::hubLocation($hub),
        ]);
        $incidentBooking->trackingEvents()->create([
            'event_name' => 'Administrative decision', 'event_type' => 'refund_approved',
            'source' => 'administrative', 'current_status' => 'IN_TRANSIT', 'event_timestamp' => now(),
            ...\App\Modules\Shared\Models\OpsTrackingEvent::hubLocation($hub),
        ]);
        app(\App\Modules\Shared\Services\ShipmentGps::class)->record(
            $incidentBooking, now()->subMinutes(3)->getTimestampMs(), -0.453, 100.4,
        );

        $viewResponse = $this->actingAs($admin, 'admin')
            ->get('http://admin.fastcargo.local/dashboard');

        $viewResponse->assertStatus(200)
            ->assertSee('Network Spatial Operations Map')
            ->assertSee('data-layer-switch="cargo"', false)
            ->assertSee('data-layer-switch="actionable"', false)
            ->assertDontSee('data-layer-switch="user"', false);

        $jsonResponse = $this->actingAs($admin, 'admin')
            ->getJson('http://admin.fastcargo.local/dashboard/map-data');

        $jsonResponse->assertStatus(200)
            ->assertJsonPath('role', 'admin')
            ->assertJsonPath('default_layer', 'cargo');

        $layers = $jsonResponse->json('layers');
        $active = collect($layers['cargo']['rows'])->keyBy('id');
        $actionable = collect($layers['actionable']['rows'])->keyBy('id');
        $this->assertSame(['cargo', 'actionable'], array_keys($layers));
        $this->assertArrayHasKey($claimHoldBooking->id, $active->all());
        $this->assertNull($active[$claimHoldBooking->id]['lat']);
        $this->assertArrayNotHasKey($claimHoldBooking->id, $actionable->all());
        $this->assertArrayNotHasKey($failedLegBooking->id, $active->all());
        $this->assertSame(2, $actionable[$incidentBooking->id]['pending_tickets']);
        $this->assertSame(1, $actionable[$failedLegBooking->id]['pending_tickets']);
        $this->assertSame(-0.453, $active[$incidentBooking->id]['lat']);
        $this->assertTrue($active[$incidentBooking->id]['gps']['stale']);
        $this->assertSame('IDJKT', $active[$incidentBooking->id]['hub']['id']);
        $this->assertSame(now()->subHour()->toIso8601String(), $active[$incidentBooking->id]['hub']['recorded_at']);
        $this->assertSame((float) $hub->latitude, $actionable[$failedLegBooking->id]['lat']);
        $this->assertNull($actionable[$failedLegBooking->id]['gps']);

        OpsIncidentEscalation::where('cargo_booking_id', $failedLegBooking->id)->update(['approval_status' => OpsIncidentEscalation::STATUS_REJECTED]);
        $this->getJson('http://admin.fastcargo.local/dashboard/map-data')
            ->assertOk()->assertJsonMissing(['id' => $failedLegBooking->id]);

        // Sub-menu 1 & Sub-menu 2 endpoints for Admin Maps
        $this->actingAs($admin, 'admin')
            ->get('http://admin.fastcargo.local/maps/routes')
            ->assertStatus(200)
            ->assertSee('Routes &amp; Cargo Map', false)
            ->assertSee('id="adminRoutesMap"', false)
            ->assertDontSee('<x-cockpit-map', false);

        $routesDataResponse = $this->actingAs($admin, 'admin')
            ->getJson('http://admin.fastcargo.local/maps/routes/data')
            ->assertStatus(200);
        $routesCargoTitles = collect($routesDataResponse->json('layers.cargo.items'))->pluck('title');
        $this->assertTrue($routesCargoTitles->contains('RPN-20261106-001'));
        $this->assertTrue($routesCargoTitles->contains($claimHoldBooking->tracking_number));
        $this->assertTrue($routesCargoTitles->contains($incidentBooking->tracking_number));
        $this->assertTrue($routesCargoTitles->contains($failedLegBooking->tracking_number));
        $this->assertFalse($routesCargoTitles->contains('RPN-20261110-002'));

        // Admin map popups & Track links point to internal Admin Shipment Dossier (never public /track/)
        $claimMapItem = collect($routesDataResponse->json('layers.cargo.items'))
            ->firstWhere('title', $claimHoldBooking->tracking_number);
        $this->assertNotNull($claimMapItem);
        $this->assertSame("/shipments/{$claimHoldBooking->id}", $claimMapItem['detail_url']);
        $this->assertSame('Inspect Shipment', $claimMapItem['detail_label']);

        $this->actingAs($admin, 'admin')
            ->get("http://admin.fastcargo.local/shipments/{$claimHoldBooking->id}")
            ->assertStatus(200)
            ->assertSee('id="adminShipmentMap"', false)
            ->assertSee($claimHoldBooking->tracking_number)
            ->assertSee('Financial &amp; Governance', false);

        $this->actingAs($admin, 'admin')
            ->getJson("http://admin.fastcargo.local/shipments/{$claimHoldBooking->id}/live")
            ->assertStatus(200)
            ->assertJsonPath('cargo_status', OpsCargoBooking::STATUS_CLAIM_HOLD);

        $this->actingAs($admin, 'admin')
            ->get('http://admin.fastcargo.local/maps/network')
            ->assertStatus(200)
            ->assertSee('id="adminNetworkMap"', false)
            ->assertDontSee('<x-cockpit-map', false);

        $networkResponse = $this->actingAs($admin, 'admin')
            ->getJson('http://admin.fastcargo.local/maps/network/data');

        $networkResponse->assertStatus(200)
            ->assertJsonPath('role', 'admin')
            ->assertJsonPath('mode', 'network_drilldown');

        $networkLayers = $networkResponse->json('layers');
        $this->assertCount(10, $networkLayers['country_ops']['items']);
        $this->assertNotEmpty($networkLayers['hubs']['items']);
    }

    public function test_operator_cockpit_renders_assigned_hub_and_manifest_cargo_layers(): void
    {
        $operator = User::where('email', 'operator.id@fastcargo.com')->firstOrFail();
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $route = Route::firstOrFail();

        $dispatchBooking = $this->createPaidBooking($customer, $route, 'RPN-OP-DISPATCH-001', OpsCargoBooking::STATUS_BOOKED);
        OpsShipmentLeg::create([
            'cargo_booking_id' => $dispatchBooking->id,
            'sequence_order' => 1,
            'leg_type' => OpsShipmentLeg::TYPE_FEEDER,
            'from_hub_id' => 'IDJKT',
            'to_hub_id' => 'SGSIN',
            'transport_mode' => OpsShipmentLeg::MODE_SEA,
            'leg_fee_idr' => 250000,
            'status' => OpsShipmentLeg::STATUS_ASSIGNED,
        ]);

        $handoverBooking = $this->createPaidBooking($customer, $route, 'RPN-OP-HANDOVER-001', OpsCargoBooking::STATUS_IN_TRANSIT);
        OpsShipmentLeg::create([
            'cargo_booking_id' => $handoverBooking->id,
            'sequence_order' => 1,
            'leg_type' => OpsShipmentLeg::TYPE_FEEDER,
            'from_hub_id' => 'IDJKT',
            'to_hub_id' => 'SGSIN',
            'transport_mode' => OpsShipmentLeg::MODE_SEA,
            'leg_fee_idr' => 250000,
            'status' => OpsShipmentLeg::STATUS_ARRIVED_HUB,
        ]);

        $epodBooking = $this->createPaidBooking($customer, $route, 'RPN-OP-EPOD-001', OpsCargoBooking::STATUS_IN_TRANSIT);
        OpsShipmentLeg::create([
            'cargo_booking_id' => $epodBooking->id,
            'sequence_order' => 1,
            'leg_type' => OpsShipmentLeg::TYPE_LAST_MILE,
            'from_hub_id' => 'IDJKT',
            'to_hub_id' => null,
            'transport_mode' => OpsShipmentLeg::MODE_TRUCK,
            'leg_fee_idr' => 150000,
            'status' => OpsShipmentLeg::STATUS_IN_TRANSIT,
        ]);

        $slaBooking = $this->createPaidBooking($customer, $route, 'RPN-OP-SLA-001', OpsCargoBooking::STATUS_IN_TRANSIT);
        OpsShipmentLeg::create([
            'cargo_booking_id' => $slaBooking->id,
            'sequence_order' => 1,
            'leg_type' => OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL,
            'from_hub_id' => 'IDJKT',
            'to_hub_id' => 'SGSIN',
            'transport_mode' => OpsShipmentLeg::MODE_SEA,
            'leg_fee_idr' => 300000,
            'status' => OpsShipmentLeg::STATUS_IN_TRANSIT,
            'sla_status' => 'WARNING',
        ]);

        $healthyBooking = $this->createPaidBooking($customer, $route, 'RPN-OP-HEALTHY-001', OpsCargoBooking::STATUS_IN_TRANSIT);
        OpsShipmentLeg::create([
            'cargo_booking_id' => $healthyBooking->id,
            'sequence_order' => 1,
            'leg_type' => OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL,
            'from_hub_id' => 'IDJKT',
            'to_hub_id' => 'SGSIN',
            'transport_mode' => OpsShipmentLeg::MODE_SEA,
            'leg_fee_idr' => 300000,
            'status' => OpsShipmentLeg::STATUS_IN_TRANSIT,
            'sla_status' => 'ON_TRACK',
        ]);

        $viewResponse = $this->actingAs($operator, 'operator')
            ->get('http://operator.fastcargo.local/');

        $viewResponse->assertStatus(200)
            ->assertSee('National Operations Command (Indonesia)')
            ->assertSee('data-layer-switch="cargo"', false)
            ->assertSee('data-layer-switch="manifest"', false);

        $jsonResponse = $this->actingAs($operator, 'operator')
            ->getJson('http://operator.fastcargo.local/map-data');

        $jsonResponse->assertStatus(200)
            ->assertJsonPath('role', 'operator_country')
            ->assertJsonPath('default_layer', 'cargo')
            ->assertJsonPath('focus_country', 'ID');

        $layers = $jsonResponse->json('layers');
        $this->assertNotEmpty($layers['manifest']['items']);
        $overviewCargoTitles = collect($layers['cargo']['items'])->pluck('title');
        $this->assertFalse($overviewCargoTitles->contains('RPN-20261106-001'));
        $this->assertFalse($overviewCargoTitles->contains($healthyBooking->tracking_number));
        $this->assertTrue($overviewCargoTitles->contains($dispatchBooking->tracking_number));
        $this->assertTrue($overviewCargoTitles->contains($handoverBooking->tracking_number));
        $this->assertTrue($overviewCargoTitles->contains($epodBooking->tracking_number));
        $this->assertTrue($overviewCargoTitles->contains($slaBooking->tracking_number));

        $routesResponse = $this->actingAs($operator, 'operator')
            ->getJson('http://operator.fastcargo.local/maps/routes/data')
            ->assertStatus(200);
        $routesLayers = $routesResponse->json('layers');
        $this->assertNotEmpty($routesLayers['manifest']['items']);
        $routesCargoTitles = collect($routesLayers['cargo']['items'])->pluck('title');
        $this->assertTrue($routesCargoTitles->contains('RPN-20261106-001'));
        $this->assertTrue($routesCargoTitles->contains($healthyBooking->tracking_number));
        $this->assertTrue($routesCargoTitles->contains($dispatchBooking->tracking_number));
        $this->assertTrue($routesCargoTitles->contains($handoverBooking->tracking_number));
        $this->assertTrue($routesCargoTitles->contains($epodBooking->tracking_number));
        $this->assertTrue($routesCargoTitles->contains($slaBooking->tracking_number));
    }

    private function createPaidBooking(User $customer, Route $route, string $trackingNumber, string $cargoStatus): OpsCargoBooking
    {
        $booking = OpsCargoBooking::create([
            'tracking_number' => $trackingNumber,
            'shipper_id' => $customer->id,
            'route_id' => $route->id,
            'booking_type' => 'RETAIL_LCL',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 120,
            'total_volume_cbm' => 1.0,
            'declared_goods_value' => 5000000,
            'currency' => 'IDR',
            'cargo_status' => $cargoStatus,
        ]);

        AdmInvoice::create([
            'invoice_number' => 'INV-'.Str::upper(Str::random(8)),
            'user_id' => $customer->id,
            'cargo_booking_id' => $booking->id,
            'total_invoice_amount' => 1000000,
            'currency' => 'IDR',
            'due_date' => now()->addDays(7)->toDateString(),
            'payment_status' => AdmInvoice::STATUS_PAID_SETTLED,
            'paid_at' => now(),
        ]);

        return $booking;
    }

    public function test_customer_cockpit_map_enforces_tenant_isolation_and_active_vs_all_layers(): void
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();

        $otherUser = User::create([
            'name' => 'Competitor Shipper',
            'email' => 'competitor@example.com',
            'password' => Hash::make('password'),
            'user_type' => 'RETAIL_CUSTOMER',
            'status' => 'ACTIVE',
            'timezone' => 'Asia/Singapore',
        ]);

        $route = Route::firstOrFail();

        $otherBooking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-OTHER-999',
            'shipper_id' => $otherUser->id,
            'route_id' => $route->id,
            'booking_type' => 'RETAIL_LCL',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 100,
            'total_volume_cbm' => 1,
            'declared_goods_value' => 5000000,
            'currency' => 'IDR',
            'cargo_status' => OpsCargoBooking::STATUS_BOOKED,
        ]);

        $deliveredBooking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-DONE-'.Str::upper(Str::random(4)),
            'shipper_id' => $customer->id,
            'route_id' => $route->id,
            'booking_type' => 'RETAIL_LCL',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 250,
            'total_volume_cbm' => 1.5,
            'declared_goods_value' => 12000000,
            'currency' => 'IDR',
            'cargo_status' => OpsCargoBooking::STATUS_DELIVERED,
        ]);
        AdmInvoice::create([
            'invoice_number' => 'INV-DONE-001',
            'user_id' => $customer->id,
            'cargo_booking_id' => $deliveredBooking->id,
            'total_invoice_amount' => 1200000,
            'currency' => 'IDR',
            'due_date' => now()->addDays(7)->toDateString(),
            'payment_status' => AdmInvoice::STATUS_PAID_SETTLED,
            'paid_at' => now(),
        ]);

        // Unpaid customer booking must NEVER appear on Customer Cockpit or Live Tracking maps.
        $unpaidBooking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-UNPAID-MAP',
            'shipper_id' => $customer->id,
            'route_id' => $route->id,
            'booking_type' => 'RETAIL_LCL',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 100,
            'total_volume_cbm' => 1.0,
            'declared_goods_value' => 3000000,
            'currency' => 'IDR',
            'cargo_status' => OpsCargoBooking::STATUS_BOOKED,
        ]);
        AdmInvoice::create([
            'invoice_number' => 'INV-UNPAID-MAP',
            'user_id' => $customer->id,
            'cargo_booking_id' => $unpaidBooking->id,
            'total_invoice_amount' => 500000,
            'currency' => 'IDR',
            'due_date' => now()->addDays(7)->toDateString(),
            'payment_status' => AdmInvoice::STATUS_UNPAID,
        ]);

        $viewResponse = $this->actingAs($customer, 'customer')
            ->get('http://customer.fastcargo.local/');

        $viewResponse->assertStatus(200)
            ->assertSee('My Consignment Corridor Map')
            ->assertDontSee('data-layer-switch=', false)
            ->assertDontSee('data-map-stats', false)
            ->assertDontSee('data-map-description', false)
            ->assertDontSee('data-map-exit-focus', false)
            ->assertSee('data-portal-role="customer"', false);

        $jsonResponse = $this->actingAs($customer, 'customer')
            ->getJson('http://customer.fastcargo.local/map-data');

        $jsonResponse->assertStatus(200)
            ->assertJsonPath('role', 'customer')
            ->assertJsonPath('default_layer', 'active');

        $activeTitles = collect($jsonResponse->json('layers.active.items'))->pluck('title');
        $allTitles = collect($jsonResponse->json('layers.all.items'))->pluck('title');

        $this->assertFalse($activeTitles->contains($otherBooking->tracking_number));
        $this->assertFalse($allTitles->contains($otherBooking->tracking_number));
        $this->assertFalse($activeTitles->contains($unpaidBooking->tracking_number));
        $this->assertFalse($allTitles->contains($unpaidBooking->tracking_number));
        $this->assertFalse($activeTitles->contains($deliveredBooking->tracking_number));
        $this->assertTrue($allTitles->contains($deliveredBooking->tracking_number));

        // Customer /tracking index redirects into My Bookings active filter; /tracking/{id} renders dedicated shipment map
        $seededPaid = OpsCargoBooking::where('tracking_number', 'RPN-20261106-001')->firstOrFail();
        $this->actingAs($customer, 'customer')
            ->get('http://customer.fastcargo.local/tracking')
            ->assertRedirect(route('customer.bookings.index', ['status' => 'ACTIVE_TRANSIT']));

        $this->actingAs($customer, 'customer')
            ->get("http://customer.fastcargo.local/tracking/{$seededPaid->id}")
            ->assertStatus(200)
            ->assertSee('id="shipmentMap"', false)
            ->assertSee('Door-to-Door Endpoints')
            ->assertSee('Share Tracking')
            ->assertDontSee('weatherStation')
            ->assertDontSee('open-meteo');
    }

    public function test_map_data_endpoints_require_authentication(): void
    {
        $seededPaid = OpsCargoBooking::where('tracking_number', 'RPN-20261106-001')->firstOrFail();
        $this->get('http://admin.fastcargo.local/dashboard/map-data')->assertRedirect();
        $this->get("http://admin.fastcargo.local/shipments/{$seededPaid->id}")->assertRedirect();
        $this->get("http://admin.fastcargo.local/shipments/{$seededPaid->id}/live")->assertRedirect();
        $this->get('http://operator.fastcargo.local/map-data')->assertRedirect();
        $this->get('http://customer.fastcargo.local/map-data')->assertRedirect();
    }
}
