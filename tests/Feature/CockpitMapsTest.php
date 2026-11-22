<?php

namespace Tests\Feature;

use App\Modules\Shared\Models\Address;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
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

        $viewResponse = $this->actingAs($admin, 'admin')
            ->withSession(['admin_two_factor_verified' => true])
            ->get('http://admin.fastcargo.local/dashboard');

        $viewResponse->assertStatus(200)
            ->assertSee('Network Spatial Operations Map')
            ->assertSee('data-layer-switch="cargo"', false)
            ->assertSee('data-layer-switch="ops"', false)
            ->assertDontSee('data-layer-switch="user"', false);

        $jsonResponse = $this->actingAs($admin, 'admin')
            ->withSession(['admin_two_factor_verified' => true])
            ->getJson('http://admin.fastcargo.local/dashboard/map-data');

        $jsonResponse->assertStatus(200)
            ->assertJsonPath('role', 'admin')
            ->assertJsonPath('default_layer', 'cargo');

        $layers = $jsonResponse->json('layers');
        // Seeded RPN-20261106-001 (PAID_SETTLED) appears; seeded RPN-20261110-002 (UNPAID) is excluded.
        $cargoTitles = collect($layers['cargo']['items'])->pluck('title');
        $this->assertCount(1, $layers['cargo']['items']);
        $this->assertTrue($cargoTitles->contains('RPN-20261106-001'));
        $this->assertFalse($cargoTitles->contains('RPN-20261110-002'));
        $opsTitles = collect($layers['ops']['items'])->pluck('title');
        $this->assertTrue($opsTitles->contains('Head Operator'));
        $this->assertCount(11, $layers['ops']['items']);
        $this->assertArrayNotHasKey('user', $layers);

        // Sub-menu 1 & Sub-menu 2 endpoints for Admin Maps
        $this->actingAs($admin, 'admin')
            ->withSession(['admin_two_factor_verified' => true])
            ->get('http://admin.fastcargo.local/maps/routes')
            ->assertStatus(200)
            ->assertSee('Routes &amp; Cargo Map', false)
            ->assertSee('id="adminRoutesMap"', false)
            ->assertDontSee('<x-cockpit-map', false);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_two_factor_verified' => true])
            ->get('http://admin.fastcargo.local/maps/network')
            ->assertStatus(200)
            ->assertSee('id="adminNetworkMap"', false)
            ->assertDontSee('<x-cockpit-map', false);

        $networkResponse = $this->actingAs($admin, 'admin')
            ->withSession(['admin_two_factor_verified' => true])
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
        $operator = User::where('email', 'operator@fastcargo.com')->firstOrFail();

        $viewResponse = $this->actingAs($operator, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->get('http://operator.fastcargo.local/');

        $viewResponse->assertStatus(200)
            ->assertSee('Tanjung Priok Port (IDJKT)')
            ->assertSee('Station Dispatch &amp; Fleet Map', false)
            ->assertSee('data-layer-switch="manifest"', false)
            ->assertSee('data-layer-switch="cargo"', false);

        $jsonResponse = $this->actingAs($operator, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->getJson('http://operator.fastcargo.local/map-data');

        $jsonResponse->assertStatus(200)
            ->assertJsonPath('role', 'operator')
            ->assertJsonPath('default_layer', 'manifest')
            ->assertJsonPath('hub_anchor.id', 'IDJKT');

        $layers = $jsonResponse->json('layers');
        $this->assertNotEmpty($layers['manifest']['items']);
        $this->assertNotEmpty($layers['cargo']['items']);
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
            ->withSession(['customer_two_factor_verified' => true])
            ->get('http://customer.fastcargo.local/');

        $viewResponse->assertStatus(200)
            ->assertSee('My Consignment Corridor Map')
            ->assertSee('data-layer-switch="active"', false)
            ->assertSee('data-layer-switch="all"', false);

        $jsonResponse = $this->actingAs($customer, 'customer')
            ->withSession(['customer_two_factor_verified' => true])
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

        // Live Tracking page also shows only PAID_SETTLED bookings and hides UNPAID orders
        $this->actingAs($customer, 'customer')
            ->withSession(['customer_two_factor_verified' => true])
            ->get('http://customer.fastcargo.local/tracking')
            ->assertStatus(200)
            ->assertSee('RPN-20261106-001')
            ->assertDontSee('RPN-UNPAID-MAP')
            ->assertSee('btnShowAllShipments', false);
    }

    public function test_map_data_endpoints_require_authentication(): void
    {
        $this->get('http://admin.fastcargo.local/dashboard/map-data')->assertRedirect();
        $this->get('http://operator.fastcargo.local/map-data')->assertRedirect();
        $this->get('http://customer.fastcargo.local/map-data')->assertRedirect();
    }
}
