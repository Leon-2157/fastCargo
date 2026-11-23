<?php

namespace Tests\Feature;

use App\Modules\Customer\Services\BulkBookingImportService;
use App\Modules\Customer\Services\CustomerPrivacyService;
use App\Modules\Operator\Services\HubShiftHandoverService;
use App\Modules\Operator\Services\ManifestSealService;
use App\Modules\Shared\AI\AiLiveContextResolver;
use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\PromoCode;
use App\Modules\Shared\Models\SystemAnnouncement;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\ComplianceScreeningService;
use App\Modules\Shared\Services\CustomerCreditWalletService;
use App\Modules\Shared\Services\CustomsClearanceService;
use App\Modules\Shared\Services\CustomsDocumentVault;
use App\Modules\Shared\Services\HubDemurrageCalculator;
use App\Modules\Shared\Services\LandedCostEstimatorService;
use App\Modules\Shared\Services\ManifestCapacityService;
use App\Modules\Shared\Services\PromoCheckoutService;
use Database\Seeders\Stage5CustomsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Stage5CustomsWarehouseGovernanceTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_warehouse_capacity_rolls_back_excess_and_prevents_segregation_conflicts(): void
    {
        $this->seed();
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $manifest = $this->manifest(['max_weight_kg' => 30, 'max_volume_cbm' => 10]);
        $warehouse = app(ManifestCapacityService::class);
        $warehouse->assertLoadable($manifest, $this->booking($customer));
        try {
            $warehouse->assertLoadable($manifest, $this->booking($customer, 'REEFER_PERISHABLE'));
            $this->fail('Perishables must enter a certified reefer manifest.');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('reefer', $error->errors()['manifest'][0]);
        }
        $manifest->update(['max_weight_kg' => 29]);
        $this->expectException(ValidationException::class);
        $warehouse->assertLoadable($manifest, $this->booking($customer));
    }

    public function test_dwell_time_starts_charging_after_free_storage(): void
    {
        $this->freezeTime();
        $this->seed();
        AdmSystemSetting::set('demurrage_daily_rate_idr', 50_000, 'integer');
        $dwell = app(HubDemurrageCalculator::class);
        $amount = $dwell->calculate(now()->subDays(4)->subHour());
        $this->assertSame(2, $amount['overdue_days']);
        $this->assertSame(100_000.0, $amount['amount_idr']);
    }

    public function test_arrival_seal_mismatch_creates_one_incident_per_consignment(): void
    {
        $this->seed();
        Notification::fake();
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $operator = User::where('email', 'operator@fastcargo.com')->firstOrFail()->operatorProfile;
        $booking = $this->booking($customer);
        $manifest = $this->manifest([
            'status' => 'ARRIVED', 'seal_status' => 'SEALED_INTACT', 'origin_seal_number' => 'ORIGIN-A',
        ]);
        $manifest->items()->create([
            'cargo_booking_id' => $booking->id, 'container_serial_number' => 'FCGU1234567',
            'container_type' => 'DRY_20FT', 'seal_number' => 'ORIGIN-A',
        ]);
        app(ManifestSealService::class)->verify($manifest, $operator, 'ARRIVAL-B', false);
        $this->assertSame('SEAL_TAMPER_ALERT', $manifest->fresh()->seal_status);
        $this->assertDatabaseHas('ops_incident_escalations', ['cargo_booking_id' => $booking->id, 'incident_type' => 'SEAL_TAMPER_ALERT']);
    }

    public function test_csv_preview_validates_route_and_prices_without_creating_a_booking(): void
    {
        $this->seed();
        $csv = app(BulkBookingImportService::class);
        $row = ['IDBTJ', 'THBKK', 'REGULAR', '8471.30', 'Computer', 'GENERAL_CARGO', 3, 1, 1000000, '', ''];
        $before = OpsCargoBooking::count();
        $result = $csv->preview([array_combine($csv::HEADERS, $row)]);
        $this->assertSame([], $result[0]['errors']);
        $this->assertGreaterThan(0, $result[0]['total_idr']);
        $this->assertSame($before, OpsCargoBooking::count());
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $this->assertSame(1, $csv->commit($customer, $result));
        $this->assertNotNull(OpsCargoBooking::latest()->first()->invoice);
    }

    public function test_delivery_slot_refuses_unsigned_requests_and_accepts_signed_preference(): void
    {
        $this->seed();
        $booking = $this->booking(User::where('email', 'customer@example.com')->firstOrFail());
        $booking->forceFill(['delivery_preference_sent_at' => now()])->save();
        $this->get('/delivery-preference/'.$booking->id)->assertForbidden();
        $path = URL::temporarySignedRoute('delivery-preference', now()->addHour(), ['booking' => $booking], absolute: false);
        $this->get($path)->assertOk();
        $this->withHeader('Sec-Fetch-Site', 'same-origin')->post($path, ['delivery_slot_preference' => 'MORNING'])->assertRedirect();
        $this->assertSame('MORNING', $booking->fresh()->delivery_slot_preference);
    }

    public function test_off_duty_snapshot_and_delivered_rating_are_persisted(): void
    {
        $this->seed();
        $operator = User::where('email', 'operator@fastcargo.com')->firstOrFail();
        app(HubShiftHandoverService::class)->record($operator->operatorProfile, 'Review remaining documents');
        $this->assertDatabaseHas('hub_shift_handovers', ['user_id' => $operator->id, 'handover_notes' => 'Review remaining documents']);
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $booking = $this->booking($customer);
        $booking->update(['cargo_status' => 'DELIVERED']);
        $this->actingAs($customer, 'customer')->withSession(['customer_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')->post(route('customer.bookings.rating', $booking), ['rating' => 5])->assertRedirect();
        $this->assertDatabaseHas('shipment_ratings', ['cargo_booking_id' => $booking->id, 'rating' => 5]);
    }

    public function test_wallet_debits_at_most_its_balance_and_records_each_entry(): void
    {
        $this->seed();
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $booking = $this->booking($customer);
        $wallet = app(CustomerCreditWalletService::class);
        $wallet->credit($customer->id, $booking->id, 2500, 'Claim refund');
        PromoCode::create(['code' => 'FREIGHT10', 'discount_type' => 'PERCENT', 'discount_value' => 10]);
        $promo = DB::transaction(fn () => app(PromoCheckoutService::class)->reserve($booking, 5000, 'freight10', false));
        $this->assertSame(500.0, $promo['promo_discount_idr']);
        $this->assertSame(2500.0, $wallet->redeem($customer->id, $booking->id, 5000));
        $this->assertSame(0.0, (float) $customer->fresh()->credit_balance_idr);
        $this->assertDatabaseHas('customer_credit_ledgers', ['entry_type' => 'CHECKOUT_DEBIT', 'amount_idr' => -2500]);
    }

    public function test_privacy_export_and_anonymization_preserve_account_identity_key(): void
    {
        $customer = User::factory()->create(['user_type' => 'RETAIL_CUSTOMER', 'status' => 'ACTIVE']);
        $privacy = app(CustomerPrivacyService::class);
        $this->assertSame($customer->email, $privacy->export($customer)['profile']['email']);
        $privacy->anonymize($customer);
        $this->assertNotNull($customer->fresh()->anonymized_at);
        $this->assertNotSame($customer->email, $customer->fresh()->email);
    }

    public function test_help_is_available_and_broadcasts_respect_audience(): void
    {
        $this->seed();
        $this->get(route('landing.help'))->assertOk()->assertSee('Volumetric Weight');
        $this->assertNotEmpty(app(AiLiveContextResolver::class)->resolve('volumetric weight', null, 'public')['knowledge_articles']);
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();
        SystemAnnouncement::create([
            'title' => 'Hub bulletin', 'message' => 'Alternate dispatch gate', 'severity' => 'INFO',
            'target_audience' => 'OPERATOR', 'created_by' => $admin->id,
        ]);
        $this->assertSame(0, SystemAnnouncement::forAudience('LANDING')->count());
        $this->assertSame(1, SystemAnnouncement::forAudience('OPERATOR')->count());
        $this->actingAs($admin, 'admin')->withSession(['admin_two_factor_verified' => true])
            ->get(route('admin.governance.index', 'announcements'))->assertOk()->assertSee('Hub bulletin');
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $this->actingAs($customer, 'customer')->withSession(['customer_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')->post(route('customer.onboarding.complete'))->assertNoContent();
        $this->assertNotNull($customer->fresh()->onboarding_completed_at);
    }

    private function manifest(array $attributes = []): OpsManifest
    {
        return OpsManifest::create([
            'manifest_number' => 'FC-'.Str::upper(Str::random(10)),
            'origin_port_id' => 'IDBTJ', 'destination_port_id' => 'THBKK',
            'vessel_or_vehicle_name' => 'Consolidation', 'voyage_number' => '01',
            'departure_eta' => now()->addDay(), 'arrival_eta' => now()->addDays(2), ...$attributes,
        ])->refresh();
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
