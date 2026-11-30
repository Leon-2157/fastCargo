<?php

namespace Tests\Feature;

use App\Modules\Customer\Livewire\BookingWizard;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class OperatorHubGatingAndAssignmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureTestMerchant();
        $this->seed();
    }

    public function test_port_with_active_operator_scope_stays_serviceable_off_duty_and_excludes_suspended_operators(): void
    {
        // Active hubs in countries with on-duty Country Operators are serviceable.
        $activeIds = Port::withActiveOperator()->pluck('id')->all();
        $this->assertContains('IDJKT', $activeIds);
        $this->assertContains('IDSUB', $activeIds);
        $this->assertContains('SGSIN', $activeIds);

        $idProfile = OpsOperatorProfile::where('country_code', 'ID')->firstOrFail();
        $idProfile->update(['is_on_duty' => false]);
        $activeIds = Port::withActiveOperator()->pluck('id')->all();
        $this->assertContains('IDJKT', $activeIds);
        $this->assertContains('IDSUB', $activeIds);
        $this->assertContains('SGSIN', $activeIds);

        $idProfile->user->update(['status' => 'SUSPENDED']);
        $this->assertNotContains('IDSUB', Port::withActiveOperator()->pluck('id')->all());
    }

    public function test_booking_wizard_rejects_unserviceable_hubs_and_warns_when_fewer_than_two_serviceable_hubs_exist(): void
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();

        // Pending or deactivated hubs must be rejected by BookingWizard even if Country Operator is active
        Port::where('id', 'MYPKG')->update(['is_active' => false]);

        Livewire::actingAs($customer, 'customer')
            ->test(BookingWizard::class)
            ->set('originPortId', 'IDJKT')
            ->set('destinationPortId', 'MYPKG')
            ->set('serviceTier', 'REGULAR')
            ->call('nextStep')
            ->assertHasErrors(['destinationPortId']);

        Port::where('id', 'MYPKG')->update(['is_active' => true]);
        OpsOperatorProfile::where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)
            ->where('country_code', 'MY')
            ->update(['is_on_duty' => false]);

        $this->assertContains('MYPKG', Port::serviceable()->pluck('id')->all());

        Livewire::actingAs($customer, 'customer')
            ->withQueryParams(['origin' => 'IDJKT', 'destination' => 'MYPKG', 'tier' => 'REGULAR'])
            ->test(BookingWizard::class)
            ->call('nextStep')
            ->assertHasNoErrors()
            ->assertSet('currentStep', 2);

        // When fewer than 2 hubs remain serviceable, warning banner renders and submit is blocked
        Port::whereKeyNot('IDJKT')->update(['is_active' => false]);

        Livewire::actingAs($customer, 'customer')
            ->test(BookingWizard::class)
            ->assertSee('Insufficient Active Hub Coverage')
            ->set('currentStep', 2)
            ->call('proceedToPayment')
            ->assertHasErrors(['destinationPortId'])
            ->assertSet('createdBookingId', null);
    }

    public function test_booking_wizard_auto_assigns_origin_country_operator(): void
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $idProfile = OpsOperatorProfile::where('country_code', 'ID')->firstOrFail();

        Livewire::actingAs($customer, 'customer')
            ->test(BookingWizard::class)
            ->set('originPortId', 'IDJKT')
            ->set('destinationPortId', 'SGSIN')
            ->set('serviceTier', 'REGULAR')
            ->set('cargoType', 'GENERAL_CARGO')
            ->set('hsCode', '8471.30')
            ->set('declaredValue', 10000000)
            ->set('items', [[
                'item_name' => 'Test Cargo 1',
                'package_type' => 'CARTON',
                'quantity' => 1,
                'weight_kg' => 20,
                'length_cm' => 40,
                'width_cm' => 30,
                'height_cm' => 20,
                'volume_cbm' => 0.024,
                'is_dangerous_good' => false,
            ]])
            ->set('currentStep', 2)
            ->call('proceedToPayment')
            ->assertSet('currentStep', 3)
            ->assertHasNoErrors();

        $firstBooking = OpsCargoBooking::latest('created_at')
            ->whereNotIn('tracking_number', ['RPN-20261106-001', 'RPN-20261110-002'])
            ->firstOrFail();
        $this->assertSame($idProfile->id, $firstBooking->assigned_operator_id);
    }

    public function test_operator_portal_isolates_bookings_and_manifests_by_country(): void
    {
        $idOperator = User::where('email', 'operator.id@fastcargo.com')->firstOrFail();
        $sgOperator = User::where('email', 'operator.sg@fastcargo.com')->firstOrFail();
        $thOperator = User::where('email', 'operator.th@fastcargo.com')->firstOrFail();

        // Create a manifest and booking exclusively on IDSUB -> MYPKG corridor
        $subPkgRoute = Route::create([
            'id' => Str::uuid()->toString(),
            'origin_port_id' => 'IDSUB',
            'destination_port_id' => 'MYPKG',
            'transport_mode' => 'SEA',
            'transit_days' => 3,
            'base_rate_idr' => 4100000,
            'is_active' => true,
        ]);
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $subBooking = OpsCargoBooking::create([
            'id' => Str::uuid()->toString(),
            'tracking_number' => 'RPN-SUBPKG-999',
            'shipper_id' => $customer->id,
            'route_id' => $subPkgRoute->id,
            'booking_type' => 'RETAIL_LCL',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 1200,
            'total_volume_cbm' => 8,
            'declared_goods_value' => 95000000,
            'currency' => 'IDR',
            'cargo_status' => 'DRAFT',
        ]);
        AdmInvoice::create([
            'id' => Str::uuid()->toString(),
            'invoice_number' => 'INV-SUBPKG-999',
            'user_id' => $customer->id,
            'cargo_booking_id' => $subBooking->id,
            'total_invoice_amount' => 4100000,
            'currency' => 'IDR',
            'due_date' => now()->addDays(7)->toDateString(),
            'payment_status' => AdmInvoice::STATUS_PAID_SETTLED,
            'paid_at' => now(),
        ]);

        // Unpaid IDSUB booking must never surface on operator /bookings queue.
        $unpaidSubBooking = OpsCargoBooking::create([
            'id' => Str::uuid()->toString(),
            'tracking_number' => 'RPN-SUBPKG-UNPAID',
            'shipper_id' => $customer->id,
            'route_id' => $subPkgRoute->id,
            'booking_type' => 'RETAIL_LCL',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 100,
            'total_volume_cbm' => 1,
            'declared_goods_value' => 1000000,
            'currency' => 'IDR',
            'cargo_status' => 'BOOKED',
        ]);
        AdmInvoice::create([
            'id' => Str::uuid()->toString(),
            'invoice_number' => 'INV-SUBPKG-UNPAID',
            'user_id' => $customer->id,
            'cargo_booking_id' => $unpaidSubBooking->id,
            'total_invoice_amount' => 1000000,
            'currency' => 'IDR',
            'due_date' => now()->addDays(7)->toDateString(),
            'payment_status' => AdmInvoice::STATUS_UNPAID,
        ]);
        OpsManifest::create([
            'id' => Str::uuid()->toString(),
            'manifest_number' => 'MMK-SUB-PKG-999',
            'origin_port_id' => 'IDSUB',
            'destination_port_id' => 'MYPKG',
            'vessel_or_vehicle_name' => 'MV Java Express',
            'voyage_number' => 'VOY-SUB-01',
            'departure_eta' => now()->addHours(6),
            'arrival_eta' => now()->addDays(3),
            'status' => 'PREPARING',
        ]);

        // 1. Indonesia Country Operator sees all paid Indonesian bookings & manifests (both IDJKT and IDSUB), NOT unpaid ones.
        $this->actingAs($idOperator, 'operator')
            ->get('http://operator.fastcargo.local/bookings')
            ->assertStatus(200)
            ->assertSee('RPN-20261106-001')
            ->assertSee('RPN-SUBPKG-999')
            ->assertDontSee('RPN-SUBPKG-UNPAID');

        $this->actingAs($idOperator, 'operator')
            ->get('http://operator.fastcargo.local/manifests')
            ->assertStatus(200)
            ->assertSee('MMK-JKT-SIN-20261106')
            ->assertSee('MMK-SUB-PKG-999');

        // 2. Singapore Country Operator sees IDJKT->SGSIN (destination SG), NOT IDSUB->MYPKG.
        $this->flushSession()->actingAs($sgOperator, 'operator')
            ->get('http://operator.fastcargo.local/bookings')
            ->assertStatus(200)
            ->assertSee('RPN-20261106-001')
            ->assertDontSee('RPN-SUBPKG-999');

        // 3. Thailand Country Operator (unrelated country) is strictly isolated across bookings, manifests, ePOD, and tracking.
        $this->flushSession()->actingAs($thOperator, 'operator')
            ->get('http://operator.fastcargo.local/bookings')
            ->assertStatus(200)
            ->assertDontSee('RPN-20261106-001')
            ->assertDontSee('RPN-SUBPKG-999');

        $jktBooking = OpsCargoBooking::where('tracking_number', 'RPN-20261106-001')->firstOrFail();
        $subManifest = OpsManifest::where('manifest_number', 'MMK-SUB-PKG-999')->firstOrFail();

        $this->actingAs($thOperator, 'operator')
            ->get("http://operator.fastcargo.local/bookings/{$jktBooking->id}")
            ->assertStatus(404);

        $this->actingAs($thOperator, 'operator')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://operator.fastcargo.local/bookings/{$subBooking->id}/approve", ['customs_channel' => 'GREEN_CHANNEL'])
            ->assertStatus(404);

        $this->actingAs($thOperator, 'operator')
            ->get("http://operator.fastcargo.local/manifests/{$subManifest->id}")
            ->assertStatus(404);

        $this->actingAs($thOperator, 'operator')
            ->get("http://operator.fastcargo.local/epod/{$subBooking->id}")
            ->assertStatus(404);

        $this->actingAs($thOperator, 'operator')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://operator.fastcargo.local/tracking/{$subBooking->id}/event", [
                'event_name' => 'Unauthorized Country Update',
                'current_status' => 'GATE_IN',
                'latitude' => -6.10,
                'longitude' => 106.88,
            ])
            ->assertStatus(404);
    }
}
