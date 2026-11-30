<?php

namespace Tests\Feature;

use App\Modules\Shared\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Stage1GlassZeroDemoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_landing_uses_crystal_glass_without_demo_controls(): void
    {
        $response = $this->get('http://fastcargo.local/');

        $response->assertStatus(200);
        $response->assertSee('fc-spacex-frame', false);
        $response->assertDontSee('data-global-starfield', false);
        $response->assertDontSee('Demo:');
        $response->assertDontSee('data-demo-track', false);
        $response->assertDontSee('Demo Customer');
    }

    public function test_auth_terminal_renders_starfield_and_orbital_chrome(): void
    {
        $customerLogin = $this->get('http://customer.fastcargo.local/login');
        $customerLogin->assertStatus(200);
        $customerLogin->assertSee('data-portal-role="customer"', false);
        $customerLogin->assertDontSee('data-global-starfield', false);
        $customerLogin->assertDontSee('CREW ACCESS // AUTHENTICATION NODE');
        $customerLogin->assertDontSee('Demo Customer');

        $operatorLogin = $this->get('http://operator.fastcargo.local/login');
        $operatorLogin->assertStatus(200);
        $operatorLogin->assertSee('data-portal-role="operator"', false);
        $operatorLogin->assertDontSee('data-global-starfield', false);
        $operatorLogin->assertDontSee('fc-spacex-frame', false);
        $operatorLogin->assertDontSee('CREW ACCESS // AUTHENTICATION NODE');
        $operatorLogin->assertDontSee('Demo Customer');

        $adminLogin = $this->get('http://admin.fastcargo.local/login');
        $adminLogin->assertStatus(200);
        $adminLogin->assertSee('data-global-starfield', false);
        $adminLogin->assertSee('fc-spacex-frame', false);
        $adminLogin->assertSee('CREW ACCESS // AUTHENTICATION NODE');
        $adminLogin->assertDontSee('Demo Customer');
    }

    public function test_customer_dashboard_renders_executive_hybrid_shell_and_real_name(): void
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $this->assertSame('Andi Pratama', $customer->name);

        $response = $this->actingAs($customer, 'customer')
            ->get('http://customer.fastcargo.local/');

        $response->assertStatus(200);
        $response->assertSee('data-portal-role="customer"', false);
        $response->assertSee('data-customer-topnav', false);
        $response->assertDontSee('data-global-starfield', false);
        $response->assertSee('data-topbar-page-title', false);
        $response->assertSee(__('dashboard.title'));
        $response->assertDontSee('SYS // NOMINAL');
        $response->assertDontSee('Copyright © FastCargo');
        $response->assertSee('Andi Pratama');
        $response->assertDontSee('Demo Customer');
        $response->assertDontSee('Demo:');
    }

    public function test_public_tracking_renders_shipment_route(): void
    {
        $response = $this->get('http://fastcargo.local/track/RPN-20261106-001');

        $response->assertStatus(200);
        $response->assertSee('data-global-starfield', false);
        $response->assertSee('id="shipmentMap"', false);
        $response->assertDontSee('SAT-LINK // ONLINE');
        $response->assertSee('fc-spacex-frame', false);
        $response->assertDontSee('Demo:');
    }

    public function test_admin_system_settings_uses_production_mail_log_labels(): void
    {
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();

        $response = $this->actingAs($admin, 'admin')
            ->get('http://admin.fastcargo.local/settings');

        $response->assertStatus(200);
        $response->assertSee('value="log"', false);
        $response->assertSee('System Log');
        $response->assertDontSee('Local Log');
        $response->assertDontSee('local log driver');
    }

    public function test_authenticated_portals_omit_footer_and_page_header_and_show_title_in_topbar(): void
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();

        $shipments = $this->actingAs($customer, 'customer')
            ->get('http://customer.fastcargo.local/bookings');
        $shipments->assertStatus(200);
        $shipments->assertSee('data-topbar-page-title', false);
        $shipments->assertSee('My Shipments');
        $shipments->assertSee('New Cargo Booking');
        $shipments->assertDontSee('Filter ASEAN consignments');
        $shipments->assertDontSee('Copyright © FastCargo');
        $shipments->assertDontSee('<footer', false);

        $profile = $this->actingAs($customer, 'customer')
            ->get('http://customer.fastcargo.local/profile');
        $profile->assertStatus(200);
        $profile->assertSee('data-topbar-page-title', false);
        $profile->assertSee('Account Profile');
        $profile->assertDontSee('Manage your shipper identity');
        $profile->assertDontSee('<footer', false);
    }
}
