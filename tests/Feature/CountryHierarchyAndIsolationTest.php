<?php

namespace Tests\Feature;

use App\Modules\Customer\Livewire\BookingWizard;
use App\Modules\Shared\Models\AdmOperatorInvitation;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\Models\User;
use Database\Seeders\AseanCountryOperatorSeeder;
use Database\Seeders\PortSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class CountryHierarchyAndIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_asean_ports_and_country_operator_seeder_produce_three_tiers_gmail_aliases_and_unique_2fa(): void
    {
        $this->assertGreaterThanOrEqual(50, Port::count());
        $this->assertDatabaseHas('ports', [
            'id' => 'IDBTJ',
            'country_code' => 'ID',
            'hub_tier' => Port::TIER_PROVINCIAL_HUB,
            'is_active' => true,
            'approval_status' => Port::APPROVAL_APPROVED,
        ]);

        // Re-running seeder stays idempotent and keeps 10 ASEAN Country Operators
        $this->seed(AseanCountryOperatorSeeder::class);

        $countryOps = OpsOperatorProfile::with('user')
            ->where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)
            ->get();

        $this->assertCount(10, $countryOps);

        foreach ($countryOps as $profile) {
            $cc = strtolower((string) $profile->country_code);
            $this->assertNull($profile->assigned_hub_id);
            $this->assertStringContainsString("+{$cc}@", (string) $profile->user->email);
            $this->assertMatchesRegularExpression('/^\+\d{9,15}$/', (string) $profile->user->phone);
            $this->assertFalse($profile->user->hasTwoFactorEnabled());
        }

        // First login setup generates unique TOTP secrets per ON account (Opsi A)
        $idOnUser = $countryOps->firstWhere('country_code', 'ID')->user;
        $sgOnUser = $countryOps->firstWhere('country_code', 'SG')->user;

        $idSetupHtml = $this->actingAs($idOnUser, 'operator')
            ->get('http://operator.fastcargo.local/two-factor/setup')
            ->assertStatus(200)
            ->getContent();
        $sgSetupHtml = $this->flushSession()->actingAs($sgOnUser, 'operator')
            ->get('http://operator.fastcargo.local/two-factor/setup')
            ->assertStatus(200)
            ->getContent();

        preg_match('/name="secret" value="([A-Z2-7]+)"/', $idSetupHtml, $idMatch);
        preg_match('/name="secret" value="([A-Z2-7]+)"/', $sgSetupHtml, $sgMatch);

        $this->assertNotEmpty($idMatch[1] ?? null);
        $this->assertNotEmpty($sgMatch[1] ?? null);
        $this->assertNotSame($idMatch[1], $sgMatch[1]);
    }

    public function test_two_factor_session_keys_are_isolated_per_guard_across_shared_domain(): void
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $jktOperator = User::where('email', 'operator@fastcargo.com')->firstOrFail();

        // Customer 2FA verification does not bypass Operator 2FA
        $this->actingAs($customer, 'customer')
            ->actingAs($jktOperator, 'operator')
            ->withSession(['customer_two_factor_verified' => true])
            ->get('http://operator.fastcargo.local/')
            ->assertRedirect('http://operator.fastcargo.local/two-factor/setup');

        // Logging out Customer preserves Operator & Admin 2FA verification flags
        $this->actingAs($customer, 'customer')
            ->actingAs($jktOperator, 'operator')
            ->withSession([
                'customer_two_factor_verified' => true,
                'operator_two_factor_verified' => true,
                'admin_two_factor_verified' => true,
            ])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://customer.fastcargo.local/logout')
            ->assertRedirect('http://customer.fastcargo.local/login');

        $this->assertNull(session('customer_two_factor_verified'));
        $this->assertTrue((bool) session('operator_two_factor_verified'));
        $this->assertTrue((bool) session('admin_two_factor_verified'));
    }

    public function test_admin_can_invite_and_onboard_non_asean_country_operator_via_iso_alpha2(): void
    {
        Storage::fake('local');

        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://admin.fastcargo.local/invitations', [
                'name' => 'Kenji Takahashi',
                'email' => 'on.jp@fastcargo.local',
                'phone' => '+819012345678',
                'assigned_scope_level' => OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR,
                'assigned_country_code' => 'jp',
                'assigned_role_tier' => 'OPERATOR_INTERNATIONAL',
            ])
            ->assertRedirect();

        $invitation = AdmOperatorInvitation::where('email', 'on.jp@fastcargo.local')->firstOrFail();
        $this->assertSame('JP', $invitation->assigned_country_code);
        $this->assertSame(OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR, $invitation->assigned_scope_level);
        $this->assertNull($invitation->assigned_hub_id);
        $this->assertNotEmpty($invitation->invitation_token);

        $this->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://operator.fastcargo.local/register/{$invitation->invitation_token}", [
                'password' => 'SecretPass123!',
                'password_confirmation' => 'SecretPass123!',
                'nik' => 'JP-99887766',
                'ktp_file' => UploadedFile::fake()->image('id.png'),
                'bank_name' => 'MUFG',
                'bank_account_number' => '1122334455',
                'bank_account_name' => 'Kenji Takahashi',
            ])
            ->assertRedirect('http://operator.fastcargo.local/two-factor/setup');

        $jpUser = User::where('email', 'on.jp@fastcargo.local')->firstOrFail();
        $this->assertSame('JP', $jpUser->operatorProfile->country_code);
        $this->assertSame(OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR, $jpUser->operatorProfile->scope_level);
        $this->assertNull($jpUser->operatorProfile->assigned_hub_id);
    }

    public function test_country_operator_and_hub_officer_enforce_strict_url_and_sidebar_isolation(): void
    {
        $idOnProfile = OpsOperatorProfile::with('user')
            ->where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)
            ->where('country_code', 'ID')
            ->firstOrFail();
        $idOnUser = $idOnProfile->user;

        $pjhUser = User::where('email', 'operator@fastcargo.com')->firstOrFail();

        // Entry `/` dispatches ON -> /country/dashboard (Opsi 1)
        $this->actingAs($idOnUser, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->get('http://operator.fastcargo.local/')
            ->assertRedirect('http://operator.fastcargo.local/country/dashboard');

        // ON accesses Country portal routes cleanly & sees ON sidebar
        $this->actingAs($idOnUser, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->get('http://operator.fastcargo.local/country/dashboard')
            ->assertStatus(200)
            ->assertSee('Country Overview')
            ->assertSee('Fallback Queue')
            ->assertDontSee('Manifest Builder');

        // ON is blocked from PJH terminal endpoints (403)
        foreach (['/dashboard', '/manifests', '/bookings', '/tracking', '/fleet', '/incidents', '/profile'] as $pjhPath) {
            $this->actingAs($idOnUser, 'operator')
                ->withSession(['operator_two_factor_verified' => true])
                ->get("http://operator.fastcargo.local{$pjhPath}")
                ->assertStatus(403);
        }

        // PJH is blocked from ON country endpoints (403)
        $this->flushSession();
        foreach (['/country/dashboard', '/country/bookings', '/country/maps/routes', '/country/maps/hubs', '/country/fallback', '/country/profile'] as $onPath) {
            $this->actingAs($pjhUser, 'operator')
                ->withSession(['operator_two_factor_verified' => true])
                ->get("http://operator.fastcargo.local{$onPath}")
                ->assertStatus(403);
        }

        // PJH sidebar excludes ON country navigation
        $this->actingAs($pjhUser, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->get('http://operator.fastcargo.local/')
            ->assertStatus(200)
            ->assertSee('Manifest Builder')
            ->assertDontSee('/country/dashboard');

        // Admin sidebar includes collapsible Maps sub-menu
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();
        $this->actingAs($admin, 'admin')
            ->withSession(['admin_two_factor_verified' => true])
            ->get('http://admin.fastcargo.local/dashboard')
            ->assertStatus(200)
            ->assertSee('adminMapsSubmenu')
            ->assertSee('Routes &amp; Cargo', false)
            ->assertSee('Network &amp; Hubs', false);
    }

    public function test_country_operator_proposes_hub_admin_approves_and_non_destructive_toggle_applies(): void
    {
        $idOn = OpsOperatorProfile::with('user')
            ->where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)
            ->where('country_code', 'ID')
            ->firstOrFail()
            ->user;
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();

        // Cross-country gateway reference is rejected
        $this->actingAs($idOn, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://operator.fastcargo.local/country/hubs/propose', [
                'id' => 'IDMLG',
                'name' => 'Malang Inland Hub',
                'city' => 'Malang',
                'hub_tier' => Port::TIER_LOCAL_HUB,
                'latitude' => -7.9666,
                'longitude' => 112.6326,
                'service_radius_km' => 45,
                'parent_hub_id' => 'SGSIN',
            ])
            ->assertSessionHasErrors('parent_hub_id');

        // Valid proposal creates PENDING inactive hub
        $this->actingAs($idOn, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://operator.fastcargo.local/country/hubs/propose', [
                'id' => 'IDMLG',
                'name' => 'Malang Inland Hub',
                'city' => 'Malang',
                'hub_tier' => Port::TIER_LOCAL_HUB,
                'latitude' => -7.9666,
                'longitude' => 112.6326,
                'service_radius_km' => 45,
                'parent_hub_id' => 'IDSUB',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('ports', [
            'id' => 'IDMLG',
            'country_code' => 'ID',
            'approval_status' => Port::APPROVAL_PENDING,
            'is_active' => false,
            'proposed_by_user_id' => $idOn->id,
        ]);
        $this->assertNotContains('IDMLG', Port::serviceable()->pluck('id')->all());

        // ON cannot activate an unapproved hub before Admin approval
        $this->actingAs($idOn, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://operator.fastcargo.local/country/hubs/IDMLG/toggle')
            ->assertSessionHas('error');

        $this->assertFalse((bool) Port::findOrFail('IDMLG')->is_active);

        // Admin reviews pending hub on Network page & approves it
        $this->actingAs($admin, 'admin')
            ->withSession(['admin_two_factor_verified' => true])
            ->get('http://admin.fastcargo.local/maps/network')
            ->assertStatus(200)
            ->assertSee('IDMLG')
            ->assertSee('Malang Inland Hub');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://admin.fastcargo.local/hubs/IDMLG/approve')
            ->assertRedirect();

        $this->assertContains('IDMLG', Port::serviceable()->pluck('id')->all());

        // Non-destructive deactivation preserves row but removes hub from serviceable list
        $this->actingAs($idOn, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://operator.fastcargo.local/country/hubs/IDMLG/toggle')
            ->assertRedirect();

        $hub = Port::findOrFail('IDMLG');
        $this->assertFalse((bool) $hub->is_active);
        $this->assertSame(Port::APPROVAL_APPROVED, $hub->approval_status);
        $this->assertNotContains('IDMLG', Port::serviceable()->pluck('id')->all());
    }

    public function test_empty_hub_routes_to_on_fallback_and_transfers_only_draft_booked_on_pjh_duty(): void
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $idOnProfile = OpsOperatorProfile::with('user')
            ->where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)
            ->where('country_code', 'ID')
            ->firstOrFail();
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();

        // Ensure IDBTJ (Banda Aceh) has NO PJH yet so it routes to ID Country Operator fallback
        OpsOperatorProfile::where('assigned_hub_id', 'IDBTJ')->delete();

        Livewire::actingAs($customer, 'customer')
            ->test(BookingWizard::class)
            ->set('originPortId', 'IDBTJ')
            ->set('destinationPortId', 'SGSIN')
            ->set('serviceTier', 'REGULAR')
            ->set('cargoType', 'GENERAL_CARGO')
            ->set('hsCode', '8471.30')
            ->set('declaredValue', 10000000)
            ->set('items', [[
                'item_name' => 'Coffee Beans',
                'package_type' => 'CARTON',
                'quantity' => 2,
                'weight_kg' => 25,
                'length_cm' => 40,
                'width_cm' => 30,
                'height_cm' => 20,
                'volume_cbm' => 0.048,
                'is_dangerous_good' => false,
            ]])
            ->set('currentStep', 2)
            ->call('proceedToPayment')
            ->assertSet('currentStep', 3)
            ->assertHasNoErrors();

        $draftBooking = OpsCargoBooking::where('assigned_operator_id', $idOnProfile->id)
            ->latest('created_at')
            ->firstOrFail();

        // Create an IN_TRANSIT/SAILING fallback shipment that MUST remain with ON after PJH joins
        $btjSinRoute = Route::firstOrCreate(
            [
                'origin_port_id' => 'IDBTJ',
                'destination_port_id' => 'SGSIN',
                'transport_mode' => 'SEA',
            ],
            [
                'id' => Str::uuid()->toString(),
                'transit_days' => 5,
                'base_rate_idr' => 5200000,
                'is_active' => true,
            ]
        );

        $sailingBooking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-BTJ-SAIL-01',
            'shipper_id' => $customer->id,
            'route_id' => $btjSinRoute->id,
            'assigned_operator_id' => $idOnProfile->id,
            'hs_code' => '8471.30',
            'booking_type' => 'RETAIL_LCL',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 300,
            'total_volume_cbm' => 2.0,
            'declared_goods_value' => 20000000,
            'currency' => 'IDR',
            'cargo_status' => OpsCargoBooking::STATUS_SAILING,
        ]);

        // ON proposes PJH candidate for IDBTJ -> queued as PENDING_REVIEW without token
        $this->actingAs($idOnProfile->user, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://operator.fastcargo.local/country/pjh/propose', [
                'name' => 'Cut Nyak Aceh Officer',
                'email' => 'pjh.idbtj@fastcargo.local',
                'phone' => '+6281122334455',
                'assigned_hub_id' => 'IDBTJ',
                'assigned_role_tier' => 'OPERATOR_DOMESTIC',
            ])
            ->assertRedirect();

        $pjhInvite = AdmOperatorInvitation::where('email', 'pjh.idbtj@fastcargo.local')->firstOrFail();
        $this->assertSame(AdmOperatorInvitation::STATUS_PENDING_REVIEW, $pjhInvite->status);
        $this->assertSame($idOnProfile->user_id, $pjhInvite->proposed_by_user_id);
        $this->assertNull($pjhInvite->invitation_token);

        // Admin approves proposed PJH
        $this->actingAs($admin, 'admin')
            ->withSession(['admin_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://admin.fastcargo.local/invitations/{$pjhInvite->id}/approve", [
                'assigned_scope_level' => OpsOperatorProfile::SCOPE_HUB_OPERATOR,
                'assigned_country_code' => 'ID',
                'assigned_hub_id' => 'IDBTJ',
                'assigned_role_tier' => 'OPERATOR_DOMESTIC',
            ])
            ->assertRedirect();

        // Create PJH profile OFF_DUTY first, then toggle ON_DUTY via ProfileController::toggleDuty -> triggers Opsi A transfer
        $pjhUser = User::create([
            'name' => 'Cut Nyak Aceh Officer',
            'email' => 'pjh.idbtj@fastcargo.local',
            'phone' => '+6281122334455',
            'password' => Hash::make('SecretPass123!'),
            'user_type' => 'OPERATOR_USER',
            'status' => 'ACTIVE',
        ]);
        $pjhProfile = OpsOperatorProfile::create([
            'user_id' => $pjhUser->id,
            'employee_id' => 'OPS-BTJ-001',
            'scope_level' => OpsOperatorProfile::SCOPE_HUB_OPERATOR,
            'country_code' => 'ID',
            'assigned_hub_id' => 'IDBTJ',
            'role_tier' => 'OPERATOR_DOMESTIC',
            'is_on_duty' => false,
            'kpi_rating' => 5.00,
        ]);

        $this->flushSession()->actingAs($pjhUser, 'operator')
            ->withSession(['operator_two_factor_verified' => true])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://operator.fastcargo.local/profile/duty')
            ->assertRedirect();

        $draftBooking->refresh();
        $sailingBooking->refresh();

        $this->assertSame($pjhProfile->id, $draftBooking->assigned_operator_id);
        $this->assertSame($idOnProfile->id, $sailingBooking->assigned_operator_id);
    }

    /**
     * Test AseanCountryOperatorSeeder creates 10 ON and 10 primary gateway PJH accounts without overwriting credentials (D02-02).
     */
    public function test_asean_country_and_hub_operator_seeder_is_create_only_and_seeds_primary_gateways(): void
    {
        $this->seed(PortSeeder::class);
        $this->seed(AseanCountryOperatorSeeder::class);

        // Verify all 10 countries have both ON and PJH
        foreach (AseanCountryOperatorSeeder::PRIMARY_GATEWAYS as $countryCode => $primaryGatewayId) {
            $ccLower = strtolower($countryCode);

            $onUser = User::where('username', 'on_'.$ccLower)->first();
            $this->assertNotNull($onUser, "ON user missing for {$countryCode}");
            $this->assertSame(OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR, $onUser->operatorProfile?->scope_level);

            $pjhUser = User::where('username', 'pjh_'.$ccLower)->first();
            $this->assertNotNull($pjhUser, "PJH user missing for {$countryCode}");
            $this->assertSame(OpsOperatorProfile::SCOPE_HUB_OPERATOR, $pjhUser->operatorProfile?->scope_level);
            $this->assertSame($primaryGatewayId, $pjhUser->operatorProfile?->assigned_hub_id);
            $this->assertSame('PJH-'.$countryCode.'-001', $pjhUser->operatorProfile?->employee_id);
        }

        // Alter an operator's credentials and state
        $idOn = User::where('username', 'on_id')->firstOrFail();
        $idOn->update(['password' => Hash::make('CustomOperatorPass999!'), 'status' => 'SUSPENDED']);
        $idOnProfile = $idOn->operatorProfile;
        $idOnProfile->update(['kpi_rating' => 4.25, 'is_on_duty' => false]);

        // Re-run seeder
        $this->seed(AseanCountryOperatorSeeder::class);

        // Verify credentials and mutable fields are NOT overwritten
        $idOn->refresh();
        $idOnProfile->refresh();

        $this->assertTrue(Hash::check('CustomOperatorPass999!', $idOn->password));
        $this->assertSame('SUSPENDED', $idOn->status);
        $this->assertEquals(4.25, (float) $idOnProfile->kpi_rating);
        $this->assertFalse((bool) $idOnProfile->is_on_duty);
    }
}
