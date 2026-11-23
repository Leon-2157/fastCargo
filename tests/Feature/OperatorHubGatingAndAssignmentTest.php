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
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class OperatorHubGatingAndAssignmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $sinOperator = User::create([
            'id' => Str::uuid()->toString(),
            'name' => 'Singapore Hub Operator',
            'username' => 'sgsin_operator',
            'email' => 'sgsin.operator@fastcargo.com',
            'phone' => '+65811000004',
            'password' => Hash::make('password'),
            'user_type' => 'OPERATOR_USER',
            'status' => 'ACTIVE',
        ]);
        OpsOperatorProfile::create([
            'id' => Str::uuid()->toString(),
            'user_id' => $sinOperator->id,
            'employee_id' => 'OPS-SIN-001',
            'assigned_hub_id' => 'SGSIN',
            'role_tier' => 'OPERATOR_INTERNATIONAL',
            'kpi_rating' => 4.90,
            'is_on_duty' => true,
        ]);
    }

    public function test_port_with_active_operator_scope_excludes_unstaffed_off_duty_and_suspended_operators(): void
    {
        // Seeded IDJKT and SGSIN have active on-duty operators
        $activeIds = Port::withActiveOperator()->pluck('id')->all();
        $this->assertContains('IDJKT', $activeIds);
        $this->assertContains('SGSIN', $activeIds);
        $this->assertNotContains('IDSUB', $activeIds);

        // Off-duty operator at IDSUB does not activate IDSUB
        $offDutyUser = User::create([
            'id' => Str::uuid()->toString(),
            'name' => 'Off Duty SUB Operator',
            'email' => 'offduty.sub@fastcargo.com',
            'password' => Hash::make('password'),
            'user_type' => 'OPERATOR_USER',
            'status' => 'ACTIVE',
        ]);
        $subProfile = OpsOperatorProfile::create([
            'id' => Str::uuid()->toString(),
            'user_id' => $offDutyUser->id,
            'employee_id' => 'OPS-SUB-001',
            'assigned_hub_id' => 'IDSUB',
            'role_tier' => 'OPERATOR_DOMESTIC',
            'kpi_rating' => 4.80,
            'is_on_duty' => false,
        ]);

        $this->assertNotContains('IDSUB', Port::withActiveOperator()->pluck('id')->all());

        // Turning on duty activates IDSUB
        $subProfile->update(['is_on_duty' => true]);
        $this->assertContains('IDSUB', Port::withActiveOperator()->pluck('id')->all());

        // Suspending the operator user deactivates IDSUB again
        $offDutyUser->update(['status' => 'SUSPENDED']);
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

        // When a hub has neither an active on-duty PJH nor an active on-duty ON fallback, it is not serviceable
        Port::where('id', 'MYPKG')->update(['is_active' => true]);
        OpsOperatorProfile::where('assigned_hub_id', 'MYPKG')->update(['is_on_duty' => false]);
        OpsOperatorProfile::where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)
            ->where('country_code', 'MY')
            ->update(['is_on_duty' => false]);

        $this->assertNotContains('MYPKG', Port::serviceable()->pluck('id')->all());

        Livewire::actingAs($customer, 'customer')
            ->test(BookingWizard::class)
            ->set('originPortId', 'IDJKT')
            ->set('destinationPortId', 'MYPKG')
            ->set('serviceTier', 'REGULAR')
            ->call('nextStep')
            ->assertHasErrors(['destinationPortId']);

        // When fewer than 2 hubs remain serviceable, warning banner renders and submit is blocked
        OpsOperatorProfile::query()->update(['is_on_duty' => false]);
        OpsOperatorProfile::where('assigned_hub_id', 'IDJKT')->update(['is_on_duty' => true]);

        Livewire::actingAs($customer, 'customer')
            ->test(BookingWizard::class)
            ->assertSee('Insufficient Active Hub Coverage')
            ->set('currentStep', 2)
            ->call('proceedToPayment')
            ->assertHasErrors(['originPortId']);
    }

    public function test_booking_wizard_auto_assigns_least_loaded_active_operator_with_kpi_tie_breaker(): void
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $jktPrimaryProfile = OpsOperatorProfile::where('employee_id', 'OPS-JKT-001')->firstOrFail();

        // OPS-JKT-001 already has 2 active seeded bookings (SAILING + BOOKED).
        // Turn off duty on seeded PJH-ID-001 so the test isolates OPS-JKT-002 vs OPS-JKT-003 tie-breaker.
        OpsOperatorProfile::where('employee_id', 'PJH-ID-001')->update(['is_on_duty' => false]);

        // Create two additional active on-duty operators at IDJKT with 0 active bookings and different KPI ratings.
        $opLowKpiUser = User::create([
            'id' => Str::uuid()->toString(),
            'name' => 'Jakarta Operator B',
            'email' => 'jkt.b@fastcargo.com',
            'password' => Hash::make('password'),
            'user_type' => 'OPERATOR_USER',
            'status' => 'ACTIVE',
        ]);
        $opLowKpiProfile = OpsOperatorProfile::create([
            'id' => Str::uuid()->toString(),
            'user_id' => $opLowKpiUser->id,
            'employee_id' => 'OPS-JKT-002',
            'assigned_hub_id' => 'IDJKT',
            'role_tier' => 'OPERATOR_INTERNATIONAL',
            'kpi_rating' => 4.70,
            'is_on_duty' => true,
        ]);

        $opHighKpiUser = User::create([
            'id' => Str::uuid()->toString(),
            'name' => 'Jakarta Operator C',
            'email' => 'jkt.c@fastcargo.com',
            'password' => Hash::make('password'),
            'user_type' => 'OPERATOR_USER',
            'status' => 'ACTIVE',
        ]);
        $opHighKpiProfile = OpsOperatorProfile::create([
            'id' => Str::uuid()->toString(),
            'user_id' => $opHighKpiUser->id,
            'employee_id' => 'OPS-JKT-003',
            'assigned_hub_id' => 'IDJKT',
            'role_tier' => 'OPERATOR_INTERNATIONAL',
            'kpi_rating' => 4.98,
            'is_on_duty' => true,
        ]);

        // Booking 1: Both OPS-JKT-002 and OPS-JKT-003 have 0 active bookings -> tie-breaker selects OPS-JKT-003 (KPI 4.98)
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

        $firstBooking = OpsCargoBooking::latest('created_at')->whereNotIn('tracking_number', ['RPN-20261106-001', 'RPN-20261110-002'])->firstOrFail();
        $this->assertSame($opHighKpiProfile->id, $firstBooking->assigned_operator_id);

        // Booking 2: Now OPS-JKT-003 has 1 active booking and OPS-JKT-002 has 0 -> selects least-loaded OPS-JKT-002
        Livewire::actingAs($customer, 'customer')
            ->test(BookingWizard::class)
            ->set('originPortId', 'IDJKT')
            ->set('destinationPortId', 'SGSIN')
            ->set('serviceTier', 'REGULAR')
            ->set('cargoType', 'GENERAL_CARGO')
            ->set('hsCode', '8471.30')
            ->set('declaredValue', 10000000)
            ->set('items', [[
                'item_name' => 'Test Cargo 2',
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

        $secondBooking = OpsCargoBooking::where('id', '!=', $firstBooking->id)
            ->whereNotIn('tracking_number', ['RPN-20261106-001', 'RPN-20261110-002'])
            ->latest('created_at')
            ->firstOrFail();
        $this->assertSame($opLowKpiProfile->id, $secondBooking->assigned_operator_id);
        $this->assertNotSame($jktPrimaryProfile->id, $secondBooking->assigned_operator_id);
    }

    public function test_operator_portal_isolates_bookings_and_manifests_by_assigned_hub(): void
    {
        $jktOperator = User::where('email', 'operator@fastcargo.com')->firstOrFail();
        $sinOperator = User::where('email', 'sgsin.operator@fastcargo.com')->firstOrFail();

        $subOperator = User::create([
            'id' => Str::uuid()->toString(),
            'name' => 'Surabaya Hub Operator',
            'email' => 'sub.operator@fastcargo.com',
            'password' => Hash::make('password'),
            'user_type' => 'OPERATOR_USER',
            'status' => 'ACTIVE',
        ]);
        OpsOperatorProfile::create([
            'id' => Str::uuid()->toString(),
            'user_id' => $subOperator->id,
            'employee_id' => 'OPS-SUB-009',
            'assigned_hub_id' => 'IDSUB',
            'role_tier' => 'OPERATOR_DOMESTIC',
            'kpi_rating' => 4.85,
            'is_on_duty' => true,
        ]);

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

        // Unpaid IDSUB booking must never surface on hub operator /bookings queue.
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

        // 1. Jakarta operator (IDJKT) sees IDJKT->SGSIN bookings/manifests, NOT IDSUB->MYPKG
        $jktBookingsPage = $this->actingAs($jktOperator, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->get('http://operator.fastcargo.local/bookings');
        $jktBookingsPage->assertStatus(200)
            ->assertSee('RPN-20261106-001')
            ->assertDontSee('RPN-SUBPKG-999');

        $jktDashboard = $this->actingAs($jktOperator, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->get('http://operator.fastcargo.local/');
        $jktDashboard->assertStatus(200)
            ->assertSee('MMK-JKT-SIN-20261106')
            ->assertDontSee('MMK-SUB-PKG-999');

        // 2. Singapore operator (SGSIN, destination hub of IDJKT->SGSIN) also sees IDJKT->SGSIN bookings
        $sinBookingsPage = $this->flushSession()->actingAs($sinOperator, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->get('http://operator.fastcargo.local/bookings');
        $sinBookingsPage->assertStatus(200)
            ->assertSee('RPN-20261106-001')
            ->assertDontSee('RPN-SUBPKG-999');

        // 3. Surabaya operator (IDSUB) sees RPN-SUBPKG-999, NOT RPN-20261106-001, and gets 404 on IDJKT booking detail/approve
        $subBookingsPage = $this->flushSession()->actingAs($subOperator, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->get('http://operator.fastcargo.local/bookings');
        $subBookingsPage->assertStatus(200)
            ->assertSee('RPN-SUBPKG-999')
            ->assertDontSee('RPN-SUBPKG-UNPAID')
            ->assertDontSee('RPN-20261106-001');

        $jktBooking = OpsCargoBooking::where('tracking_number', 'RPN-20261106-001')->firstOrFail();
        $this->actingAs($subOperator, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->get("http://operator.fastcargo.local/bookings/{$jktBooking->id}")
            ->assertStatus(404);

        $this->flushSession()->actingAs($jktOperator, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://operator.fastcargo.local/bookings/{$subBooking->id}/approve")
            ->assertStatus(404);

        // 4. Hub isolation also applies across manifests, tracking events, ePOD, and incidents
        $subManifest = OpsManifest::where('manifest_number', 'MMK-SUB-PKG-999')->firstOrFail();

        $this->actingAs($jktOperator, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->get("http://operator.fastcargo.local/manifests/{$subManifest->id}")
            ->assertStatus(404);

        $this->actingAs($jktOperator, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->get("http://operator.fastcargo.local/epod/{$subBooking->id}")
            ->assertStatus(404);

        $this->actingAs($jktOperator, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://operator.fastcargo.local/tracking/{$subBooking->id}/event", [
                'event_name' => 'Unauthorized Hub Update',
                'current_status' => 'GATE_IN',
                'latitude' => -6.10,
                'longitude' => 106.88,
            ])
            ->assertStatus(404);
    }
}
