<?php

namespace Tests\Feature;

use App\Modules\Customer\Livewire\BookingWizard;
use App\Modules\Shared\Models\AdmOperatorInvitation;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
use Database\Seeders\AseanCountryOperatorSeeder;
use Database\Seeders\PortSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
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

    public function test_asean_ports_and_country_operator_seeder_produce_three_tiers_gmail_aliases(): void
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
            $this->assertSame("operator.{$cc}@fastcargo.com", (string) $profile->user->email);
            $this->assertMatchesRegularExpression('/^\+\d{9,15}$/', (string) $profile->user->phone);
        }
    }

    public function test_customer_session_does_not_authenticate_other_portals(): void
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();

        $this->actingAs($customer, 'customer')
            ->get('http://operator.fastcargo.local/')
            ->assertRedirect(route('operator.login'));
        $this->get('http://admin.fastcargo.local/dashboard')->assertRedirect(route('admin.login'));

        $this->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://customer.fastcargo.local/logout')
            ->assertRedirect(route('customer.login'));
        $this->assertGuest('customer');
    }

    public function test_landing_application_and_admin_approval_onboards_non_asean_country_operator_via_iso_alpha2(): void
    {
        Storage::fake('local');

        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();

        $this->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://fastcargo.local/apply/operator', [
                'name' => 'Kenji Takahashi',
                'email' => 'on.jp@fastcargo.local',
                'phone' => '+819012345678',
                'hub_name' => 'Tokyo Freight Gateway',
                'city' => 'Tokyo, Japan',
                'country_code' => 'JP',
            ])
            ->assertRedirect();

        $invitation = AdmOperatorInvitation::where('email', 'on.jp@fastcargo.local')->firstOrFail();
        $this->assertSame('JP', $invitation->assigned_country_code);
        $this->assertSame(OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR, $invitation->assigned_scope_level);
        $this->assertNull($invitation->assigned_hub_id);

        $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://admin.fastcargo.local/invitations/{$invitation->id}/approve", [
                'assigned_country_code' => 'JP',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $invitation->refresh();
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
            ->assertRedirect(route('operator.dashboard'));

        $jpUser = User::where('email', 'on.jp@fastcargo.local')->firstOrFail();
        $this->assertSame('JP', $jpUser->operatorProfile->country_code);
        $this->assertSame(OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR, $jpUser->operatorProfile->scope_level);
        $this->assertNull($jpUser->operatorProfile->assigned_hub_id);
    }

    public function test_country_operator_unified_portal_and_admin_navigation(): void
    {
        $idOnProfile = OpsOperatorProfile::with('user')
            ->where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)
            ->where('country_code', 'ID')
            ->firstOrFail();
        $idOnUser = $idOnProfile->user;

        // Entry `/` renders unified Country Operations Command directly.
        $this->actingAs($idOnUser, 'operator')
            ->get('http://operator.fastcargo.local/')
            ->assertStatus(200)
            ->assertSee('National Operations Command')
            ->assertSee('Hubs Network')
            ->assertSee('Manifests');

        // Legacy /country/dashboard redirects cleanly to unified dashboard; fallback desk is removed.
        $this->actingAs($idOnUser, 'operator')
            ->get('http://operator.fastcargo.local/country/dashboard')
            ->assertRedirect(route('operator.dashboard'));

        $this->actingAs($idOnUser, 'operator')
            ->get('http://operator.fastcargo.local/country/fallback')
            ->assertStatus(404);

        // Unified Country Operator accesses all operational modules directly.
        foreach (['/dashboard', '/manifests', '/bookings', '/maps/routes', '/maps/hubs', '/tracking', '/fleet', '/incidents', '/earnings', '/profile'] as $path) {
            $this->actingAs($idOnUser, 'operator')
                ->get("http://operator.fastcargo.local{$path}")
                ->assertStatus(200);
        }

        // Admin sidebar includes collapsible Maps sub-menu.
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();
        $this->actingAs($admin, 'admin')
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
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://operator.fastcargo.local/hubs/propose', [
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
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://operator.fastcargo.local/hubs/propose', [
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
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://operator.fastcargo.local/hubs/IDMLG/toggle')
            ->assertSessionHas('error');

        $this->assertFalse((bool) Port::findOrFail('IDMLG')->is_active);

        // Admin reviews pending hub on Network page & approves it
        $this->actingAs($admin, 'admin')
            ->get('http://admin.fastcargo.local/maps/network')
            ->assertStatus(200)
            ->assertSee('IDMLG')
            ->assertSee('Malang Inland Hub');

        $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://admin.fastcargo.local/hubs/IDMLG/approve')
            ->assertRedirect();

        $this->assertContains('IDMLG', Port::serviceable()->pluck('id')->all());

        // Non-destructive deactivation preserves row but removes hub from serviceable list
        $this->actingAs($idOn, 'operator')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://operator.fastcargo.local/hubs/IDMLG/toggle')
            ->assertRedirect();

        $hub = Port::findOrFail('IDMLG');
        $this->assertFalse((bool) $hub->is_active);
        $this->assertSame(Port::APPROVAL_APPROVED, $hub->approval_status);
        $this->assertNotContains('IDMLG', Port::serviceable()->pluck('id')->all());
    }

    public function test_any_active_hub_in_country_routes_directly_to_country_operator_and_pjh_propose_is_removed(): void
    {
        $this->configureTestMerchant();
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $idOnProfile = OpsOperatorProfile::with('user')
            ->where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)
            ->where('country_code', 'ID')
            ->firstOrFail();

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
        $this->assertSame($idOnProfile->id, $draftBooking->assigned_operator_id);

        // Legacy PJH nomination endpoint is removed.
        $this->actingAs($idOnProfile->user, 'operator')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://operator.fastcargo.local/country/pjh/propose', [
                'name' => 'Cut Nyak Aceh Officer',
                'email' => 'pjh.idbtj@fastcargo.local',
                'phone' => '+6281122334455',
                'assigned_hub_id' => 'IDBTJ',
            ])
            ->assertStatus(404);
    }

    /**
     * Test AseanCountryOperatorSeeder creates strictly 10 Country Operators (ON) without PJH duplicates or overwriting credentials.
     */
    public function test_asean_country_operator_seeder_is_create_only_and_seeds_ten_country_operators(): void
    {
        $this->seed(PortSeeder::class);
        $this->seed(AseanCountryOperatorSeeder::class);

        foreach (AseanCountryOperatorSeeder::PRIMARY_GATEWAYS as $countryCode => $primaryGatewayId) {
            $ccLower = strtolower($countryCode);

            $onUser = User::where('username', 'on_'.$ccLower)->first();
            $this->assertNotNull($onUser, "ON user missing for {$countryCode}");
            $this->assertSame(OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR, $onUser->operatorProfile?->scope_level);
            $this->assertNull($onUser->operatorProfile?->assigned_hub_id);
            $this->assertSame('ON-'.$countryCode.'-001', $onUser->operatorProfile?->employee_id);

            $this->assertNull(User::where('username', 'pjh_'.$ccLower)->first(), "Legacy PJH user must not exist for {$countryCode}");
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
