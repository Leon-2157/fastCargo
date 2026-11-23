<?php

namespace Tests\Feature;

use App\Modules\Shared\AI\AiLiveContextResolver;
use App\Modules\Shared\AI\AiManager;
use App\Modules\Shared\AI\AiQuotaGuard;
use App\Modules\Shared\Livewire\AiChatWidget;
use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmLegPayout;
use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Models\CargoInspectionPhoto;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsFleetTelemetry;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\Routing\RouteTariffCalculator;
use App\Modules\Shared\Services\Routing\SmartRerouteService;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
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
        $this->flushSession()->actingAs($customer, 'customer')->withSession(['customer_two_factor_verified' => true])->post("$url/claims", $input + [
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

    public function test_ai_context_and_chat_are_isolated_by_customer(): void
    {
        $this->seed();
        $owner = User::factory()->create(['user_type' => 'RETAIL_CUSTOMER', 'status' => 'ACTIVE']);
        $other = User::factory()->create(['user_type' => 'RETAIL_CUSTOMER', 'status' => 'ACTIVE']);
        $ownBooking = $this->booking($owner);
        $otherBooking = $this->booking($other);
        $context = app(AiLiveContextResolver::class);
        $facts = $context->resolve("$ownBooking->tracking_number $otherBooking->tracking_number", $owner, 'customer');
        $this->assertSame([$ownBooking->tracking_number], array_column($facts['shipments'], 'waybill'));

        AdmSystemSetting::set('ai_provider', 'custom');
        AdmSystemSetting::set('custom_ai_base_url', 'https://ai.fastcargo.test/v1');
        AdmSystemSetting::set('custom_ai_api_key', 'fixture-key');
        AdmSystemSetting::set('custom_ai_model', 'fixture-model');
        AiManager::reset();
        Http::fake(['*' => Http::response([
            'choices' => [['message' => ['content' => 'Your shipment is moving.']]],
        ])]);

        $livewire = Livewire::actingAs($owner, 'customer');
        $livewire->test(AiChatWidget::class)
            ->set('userMessage', $ownBooking->tracking_number)->call('sendMessage')->assertSee('Your shipment is moving.');
        $this->assertDatabaseCount('ai_chat_messages', 2);
        $livewire->test(AiChatWidget::class)->call('toggleChat')->assertSee('Your shipment is moving.')->call('clearChat');
        $this->assertDatabaseCount('ai_chat_messages', 0);
    }

    public function test_ai_quota_separates_users_and_records_latency(): void
    {
        AdmSystemSetting::set('ai_rate_limit_per_min', 2);
        AdmSystemSetting::set('ai_quota_customer_daily', 2);
        $quota = app(AiQuotaGuard::class);
        $this->assertTrue($quota->allow('customer', 'first'));
        $this->assertTrue($quota->allow('customer', 'first'));
        $this->assertFalse($quota->allow('customer', 'first'));
        $this->assertTrue($quota->allow('customer', 'second'));
        $this->travel(2)->minutes();
        $this->assertFalse($quota->allow('customer', 'first'));
        $this->assertTrue($quota->allow('admin', 'first'));
        $quota->record(100, true);
        $quota->record(200, false);
        $this->assertSame(150, $quota->metrics()['average_latency_ms']);
    }

    public function test_smart_reroute_replaces_only_unstarted_legs(): void
    {
        $this->seed();
        $user = $this->asAdmin();
        $booking = $this->booking(User::factory()->create());
        $direct = Route::where('origin_port_id', 'IDJKT')->where('destination_port_id', 'SGSIN')->where('transport_mode', 'SEA')->firstOrFail();
        $first = Route::create(['origin_port_id' => 'IDJKT', 'destination_port_id' => 'IDMED', 'transport_mode' => 'SEA', 'estimated_transit_hours' => 12]);
        $second = Route::where('origin_port_id', 'IDMED')->where('destination_port_id', 'SGSIN')->where('transport_mode', 'SEA')->firstOrFail();
        $leg = $booking->shipmentLegs()->create([
            'sequence_order' => 1, 'leg_type' => 'INTERNATIONAL_LINEHAUL', 'transport_mode' => 'SEA',
            'from_hub_id' => 'IDJKT', 'to_hub_id' => 'SGSIN', 'leg_fee_idr' => 500000,
        ]);
        Http::fake();
        $service = app(SmartRerouteService::class);
        $options = $service->recommend($booking, null, $direct->id, 'admin', $user->id)['options'];
        $option = collect($options)->first(fn ($entry) => $entry['route_ids'] === [$first->id, $second->id]);
        $this->assertNotNull($option);
        $incident = $booking->customerClaims()->create([
            'incident_ticket_no' => 'CLM-REROUTE-001', 'reported_by_role' => 'CUSTOMER', 'incident_type' => 'CUSTOMER_CLAIM',
        ]);
        $this->post("http://admin.fastcargo.local/incidents/$incident->id/reroute", [
            'excluded_route' => $direct->id, 'choice' => $option['choice'], 'confirm' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertModelMissing($leg);
        $this->assertSame(['IDMED', 'SGSIN'], $booking->shipmentLegs()->orderBy('sequence_order')->pluck('to_hub_id')->all());
        $this->assertDatabaseHas('adm_immutable_audit_trails', ['action' => 'SHIPMENT_REROUTED', 'target_id' => $booking->id]);
    }

    public function test_health_headers_login_throttle_and_webhook_replay(): void
    {
        $this->seed();
        $this->getJson('http://fastcargo.local/up')->assertExactJson(['status' => 'ok'])->assertHeader('X-Frame-Options', 'DENY');
        $this->asAdmin();
        Http::fake();
        $host = 'http://admin.fastcargo.local';
        config(['app.domains.operator' => 'operator.fastcargo.local']);
        $this->get("$host/settings")->assertOk()->assertDontSee('operator.fastcargo.local')->assertSee('Check Connection');
        $this->get("$host/system-health")->assertOk()->assertSee('Failed Jobs');
        $this->getJson("$host/system-health/json")->assertJsonPath('checks.mysql.status', 'UP')
            ->assertJsonStructure(['checks' => ['redis', 'queue_worker', 'scheduler', 'soketi', 'payg', 'wag', 'ai']]);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('http://customer.fastcargo.local/login', [])->assertStatus(302);
        }
        $this->post('http://customer.fastcargo.local/login', [])->assertStatus(429);

        config(['wagateway.secret' => 'fixture-secret']);
        $headers = ['X-Gateway-Secret' => 'fixture-secret', 'X-Webhook-Nonce' => 'fixture-event'];
        $this->postJson('/api/internal/wag/status', ['ready' => true], $headers + ['X-Webhook-Timestamp' => now()->timestamp - 301])->assertForbidden();
        $headers['X-Webhook-Timestamp'] = (string) now()->timestamp;
        $this->postJson('/api/internal/wag/status', ['ready' => true], $headers)->assertJsonPath('status', 'ok');
        $this->postJson('/api/internal/wag/status', ['ready' => false], $headers)->assertJsonPath('status', 'duplicate');
    }

    public function test_recovery_codes_are_displayed_once_and_consumed_once(): void
    {
        $customer = User::factory()->create(['status' => 'ACTIVE', 'user_type' => 'RETAIL_CUSTOMER']);
        $otp = new Google2FA;
        $secret = $otp->generateSecretKey();
        $host = 'http://customer.fastcargo.local';
        $url = "$host/two-factor/recovery-codes";
        $this->actingAs($customer, 'customer')->withSession(['customer_pending_2fa_secret' => $secret])
            ->post("$host/two-factor/enable", ['code' => $otp->getCurrentOtp($secret)])->assertRedirect($url);
        $result = $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        preg_match('/[A-Z0-9]{4}-[A-Z0-9]{4}/', $result->getContent(), $matches);
        $code = $matches[0];
        $this->assertStringNotContainsString($code, $customer->fresh()->two_factor_recovery_codes);
        $this->get($url)->assertRedirect();
        $this->post("$host/two-factor/verify", ['code' => $code])->assertRedirect(route('customer.dashboard'));
        $this->post("$host/two-factor/verify", ['code' => $code])->assertSessionHasErrors('code');

        DB::table('user_active_sessions')->insert(['id' => 'alternate-session', 'user_id' => $customer->id, 'last_active_at' => now()]);
        $this->get("$host/profile")->assertOk()->assertSee('Current Device');
        $this->post("$host/profile/sessions/revoke", ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('user_active_sessions', ['id' => 'alternate-session']);
    }

    public function test_telemetry_pruning_retains_the_thirty_day_boundary(): void
    {
        $this->freezeSecond();
        $point = ['latitude' => 1.26, 'longitude' => 103.82, 'device_id' => 'vessel-reading'];
        $old = OpsFleetTelemetry::create($point + ['recorded_at' => now()->subDays(30)->subSecond()]);
        $retained = OpsFleetTelemetry::create($point + ['recorded_at' => now()->subDays(30)]);

        $this->artisan('telemetry:prune')->expectsOutput('Deleted 1 expired telemetry records.')->assertSuccessful();
        $this->assertModelMissing($old);
        $this->assertModelExists($retained);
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
