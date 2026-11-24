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
        foreach ([
            'http://customer.fastcargo.local/login',
            'http://operator.fastcargo.local/login',
            'http://admin.fastcargo.local/login',
        ] as $loginUrl) {
            $response = $this->get($loginUrl);

            $response->assertStatus(200);
            $response->assertSee('data-global-starfield', false);
            $response->assertSee('fc-spacex-frame', false);
            $response->assertSee('CREW ACCESS // AUTHENTICATION NODE');
            $response->assertDontSee('Demo Customer');
        }
    }

    public function test_customer_dashboard_renders_starfield_floating_hud_and_real_name(): void
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $this->assertSame('Andi Pratama', $customer->name);

        $response = $this->actingAs($customer, 'customer')
            ->get('http://customer.fastcargo.local/');

        $response->assertStatus(200);
        $response->assertSee('data-global-starfield', false);
        $response->assertSee('fc-spacex-frame', false);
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
