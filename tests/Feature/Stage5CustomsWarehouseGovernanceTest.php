<?php

namespace Tests\Feature;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\ComplianceScreeningService;
use App\Modules\Shared\Services\CustomsClearanceService;
use App\Modules\Shared\Services\CustomsDocumentVault;
use App\Modules\Shared\Services\LandedCostEstimatorService;
use Database\Seeders\Stage5CustomsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Stage5CustomsWarehouseGovernanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_customs_vault_and_sla_pause_are_additive(): void
    {
        $this->assertTrue(Schema::hasTable('booking_customs_documents'));
        $this->assertTrue(Schema::hasColumns('ops_shipment_legs', ['customs_status', 'sla_paused_at']));
    }

    public function test_compliance_uses_mode_and_requires_lithium_document(): void
    {
        $this->seed(Stage5CustomsSeeder::class);
        $screening = app(ComplianceScreeningService::class);

        $this->assertSame([], $screening->screen('8507.60', ['Lithium batteries'], ['SEA'], 'SG'));
        $this->assertSame('MSDS', $screening->screen('8507.60', ['Lithium batteries'], ['AIR'], 'SG')[0]->required_doc_type);
        $this->assertSame('BLOCK', $screening->screen('3602.00', ['Explosives'], ['SEA'], 'SG')[0]->action);
    }

    public function test_landed_cost_compares_normal_and_atiga_for_cross_border_cargo(): void
    {
        $this->seed(Stage5CustomsSeeder::class);
        $estimator = app(LandedCostEstimatorService::class);

        $this->assertNull($estimator->estimate('ID', 'ID', 1_000_000, 0));
        $estimate = $estimator->estimate('SG', 'ID', 1_000_000, 50_000);
        $this->assertSame(1_050_000.0, $estimate['customs_value_idr']);
        $this->assertGreaterThan($estimate['atiga']['total'], $estimate['normal']['total']);
    }

    public function test_cross_border_manifest_needs_a_verified_msds(): void
    {
        $this->seed();
        Storage::fake('local');
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $booking = $this->booking($customer, 'DANGEROUS_GOODS');
        $manifest = OpsManifest::create([
            'id' => (string) Str::uuid(), 'manifest_number' => 'FC-CUSTOMS-01',
            'origin_port_id' => 'IDBTJ', 'destination_port_id' => 'THBKK',
            'vessel_or_vehicle_name' => 'Consolidation', 'voyage_number' => '01',
            'departure_eta' => now()->addDay(), 'arrival_eta' => now()->addDays(2),
        ]);
        $manifest->items()->create([
            'cargo_booking_id' => $booking->id, 'container_serial_number' => 'FCGU1234567',
            'container_type' => 'DRY_20FT', 'seal_number' => 'PENDING_SEAL',
        ]);

        $vault = app(CustomsDocumentVault::class);
        $vault->upload($booking, $customer->id, 'MSDS', UploadedFile::fake()->create('msds.pdf', 1, 'application/pdf'));
        $document = $booking->customsDocuments()->firstOrFail();
        Storage::disk('local')->assertExists($document->storage_path);
        try {
            $vault->assertManifestReady($manifest);
            $this->fail('A pending MSDS must prevent sealing.');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('MSDS', $error->errors()['manifest'][0]);
        }
        $reviewer = User::where('email', 'operator@fastcargo.com')->firstOrFail();
        $vault->review($booking, $document, $reviewer->id, ['verification_status' => 'VERIFIED']);
        $vault->assertManifestReady($manifest);
        $this->assertSame('VERIFIED', $document->fresh()->verification_status);
    }

    public function test_customs_hold_pauses_watchdog_and_preserves_the_original_deadline(): void
    {
        $this->seed();
        Notification::fake();
        $this->freezeTime();
        $booking = $this->booking(User::where('email', 'customer@example.com')->firstOrFail());
        $due = now()->addHour()->startOfSecond();
        $leg = $booking->shipmentLegs()->create([
            'sequence_order' => 1, 'leg_type' => 'INTERNATIONAL_LINEHAUL',
            'from_hub_id' => 'IDBTJ', 'to_hub_id' => 'THBKK', 'transport_mode' => 'SEA',
            'leg_fee_idr' => 0, 'status' => 'IN_TRANSIT', 'sla_due_at' => $due,
        ]);

        $service = app(CustomsClearanceService::class);
        $service->update($leg, ['customs_status' => 'CUSTOMS_HOLD', 'customs_notes' => 'Replace packing list']);
        $paused = $leg->fresh()->sla_paused_at;
        $this->travel(2)->hours();
        $service->update($leg, ['customs_status' => 'CUSTOMS_HOLD', 'customs_notes' => 'Replace packing list']);
        $this->assertEquals($paused, $leg->fresh()->sla_paused_at);
        $this->artisan('ops:check-sla-breaches')->assertSuccessful();
        $this->assertNotSame('BREACHED', $leg->fresh()->sla_status);
        $service->update($leg, ['customs_status' => 'GREEN_CLEARED']);
        $leg->refresh();
        $this->assertSame('RELEASED', $leg->customs_status);
        $this->assertNull($leg->sla_paused_at);
        $this->assertEquals($due->addHours(2), $leg->sla_due_at);
    }

    private function booking(User $customer, string $cargoType = 'GENERAL_CARGO'): OpsCargoBooking
    {
        return OpsCargoBooking::create([
            'tracking_number' => 'RPN-'.Str::upper(Str::random(10)), 'shipper_id' => $customer->id,
            'origin_hub_id' => 'IDBTJ', 'destination_hub_id' => 'THBKK',
            'cargo_type' => $cargoType, 'total_weight_kg' => 30, 'total_volume_cbm' => 2,
            'declared_goods_value' => 1_000_000, 'cargo_status' => 'BOOKED',
        ]);
    }
}
