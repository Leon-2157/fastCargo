<?php

namespace Tests\Feature;

use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmLegPayout;
use App\Modules\Shared\Models\CargoInspectionPhoto;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\Routing\RouteTariffCalculator;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Stage4GovernanceAiSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Sec-Fetch-Site' => 'same-origin']);
    }

    public function test_corridor_updates_feed_tariffs_invalidate_caches_and_leave_an_audit_trail(): void
    {
        $this->seed();
        $this->asAdmin();
        $host = 'http://admin.fastcargo.local';
        $this->get("$host/corridors")->assertOk();
        Cache::put('landing:corridors', 'stale');
        Cache::put('cockpit:routes', 'stale');
        $data = ['origin_port_id' => 'SGSIN', 'destination_port_id' => 'IDJKT', 'transport_mode' => 'AIR',
            'base_rate_per_kg' => 2200, 'estimated_transit_hours' => 18, 'is_active' => true];
        $this->post("$host/corridors", $data)->assertSessionHasNoErrors();
        $this->assertNull(Cache::get('landing:corridors'));
        $this->assertNull(Cache::get('cockpit:routes'));
        $route = Route::where($data)->firstOrFail();
        $this->post("$host/corridors", $data)->assertSessionHasErrors('destination_port_id');
        $this->put("$host/corridors/$route->id", array_replace($data, ['base_rate_per_kg' => 2400]))->assertSessionHasNoErrors();
        $this->put("$host/corridors/surcharges", [
            'regular_multiplier' => 1.25, 'express_multiplier' => 1.8, 'reefer_perishable_premium' => 0.2, 'hazmat_premium' => 0.4,
        ])->assertSessionHasNoErrors();
        $tariffs = app(RouteTariffCalculator::class);
        $this->assertEquals(3600.0, $tariffs->linehaulFee($route->originPort, $route->destinationPort, 1, $tariffs->resolveMultiplier('REGULAR', 'PERISHABLE'), true, 'AIR'));
        $this->post("$host/corridors/$route->id/toggle")->assertSessionHasNoErrors();
        $this->assertNull($tariffs->corridor('SGSIN', 'IDJKT', 'AIR'));
        $this->assertDatabaseHas('adm_immutable_audit_trails', ['action' => 'CORRIDOR_TOGGLED', 'target_id' => $route->id]);
    }

    public function test_claim_upload_is_owned_and_visible_to_reviewers(): void
    {
        $this->seed();
        Storage::fake('local');
        Notification::fake();
        $customer = User::factory()->create();
        $booking = $this->booking($customer);
        $operator = User::where('email', 'operator@fastcargo.com')->firstOrFail();
        $booking->update(['assigned_operator_id' => $operator->operatorProfile->id]);
        $url = "http://customer.fastcargo.local/bookings/$booking->id";
        $input = ['category' => 'DAMAGED', 'description' => 'Carton arrived with a broken seal.'];
        $this->actingAs(User::factory()->create(), 'customer')
            ->withSession(['customer_two_factor_verified' => true])->post("$url/claims", $input)->assertNotFound();
        $this->actingAs($customer, 'customer')->post("$url/claims", $input + [
            'photo' => UploadedFile::fake()->image('evidence.png', 50, 50),
        ])->assertRedirect($url);
        $claim = OpsIncidentEscalation::where('cargo_booking_id', $booking->id)->sole();
        $this->assertSame('CUSTOMER', $claim->reported_by_role);
        Storage::disk('local')->assertExists(CargoInspectionPhoto::where('incident_escalation_id', $claim->id)->sole()->storage_path);
        Notification::assertSentTo($operator, ShipmentStatusNotification::class);
        $this->post("$url/claims", $input)->assertSessionHasErrors('category');
    }

    public function test_disbursement_reference_persists_and_reports_export(): void
    {
        $this->seed();
        $admin = $this->asAdmin();
        $operator = User::where('email', 'operator@fastcargo.com')->firstOrFail();
        $booking = $this->booking(User::factory()->create());
        $leg = $booking->shipmentLegs()->create([
            'sequence_order' => 1, 'leg_type' => 'FIRST_MILE', 'transport_mode' => 'TRUCK',
            'from_hub_id' => 'IDJKT', 'to_hub_id' => 'IDJKT', 'leg_fee_idr' => 50000,
        ]);
        $payout = AdmLegPayout::create([
            'cargo_booking_id' => $booking->id, 'shipment_leg_id' => $leg->id, 'operator_profile_id' => $operator->operatorProfile->id,
            'payout_amount_idr' => 780000, 'settled_at' => now(),
        ]);
        $ledger = AdmEscrowLedger::create([
            'cargo_booking_id' => $booking->id, 'total_paid_amount' => 1000000, 'escrow_status' => AdmEscrowLedger::STATUS_HELD_IN_ESCROW,
            'milestone_1_pickup_amount' => 300000, 'milestone_2_sailing_amount' => 400000, 'milestone_3_delivered_amount' => 300000,
        ]);
        $host = 'http://admin.fastcargo.local';
        $transfer = "$host/finance/payouts/$payout->id/disburse";
        $this->post($transfer, ['disbursement_reference' => 'BANK-4832'])->assertSessionHasErrors('disbursement_reference');
        $ledger->update(['escrow_status' => AdmEscrowLedger::STATUS_FULLY_SETTLED]);
        $this->post($transfer, ['disbursement_reference' => 'BANK-4832'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('adm_leg_payouts', ['id' => $payout->id, 'disbursement_reference' => 'BANK-4832', 'disbursed_by' => $admin->id]);
        $csv = $this->get("$host/finance/payouts/export")->assertOk()->streamedContent();
        $this->assertStringContainsString('BANK-4832', $csv);
        $pdf = $this->get("$host/reports/export-pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    private function asAdmin(): User
    {
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();
        $this->actingAs($admin, 'admin')->withSession(['admin_two_factor_verified' => true]);

        return $admin;
    }

    private function booking(User $customer): OpsCargoBooking
    {
        return $customer->bookings()->create([
            'tracking_number' => 'RPN-'.fake()->unique()->numerify('########'),
            'route_id' => Route::where('origin_port_id', 'IDJKT')->firstOrFail()->id,
            'origin_hub_id' => 'IDJKT', 'destination_hub_id' => 'SGSIN', 'cargo_status' => 'IN_TRANSIT',
            'total_weight_kg' => 10, 'total_volume_cbm' => 0.1, 'declared_goods_value' => 1000000,
        ]);
    }
}
