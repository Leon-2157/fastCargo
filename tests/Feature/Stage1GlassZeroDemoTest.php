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
            ->withSession(['customer_two_factor_verified' => true])
            ->get('http://customer.fastcargo.local/');

        $response->assertStatus(200);
        $response->assertSee('data-global-starfield', false);
        $response->assertSee('fc-spacex-frame', false);
        $response->assertSee('SYS // NOMINAL');
        $response->assertSee('Andi Pratama');
        $response->assertDontSee('Demo Customer');
        $response->assertDontSee('Demo:');
    }

    public function test_public_tracking_renders_starfield_and_sat_link_hud(): void
    {
        $response = $this->get('http://fastcargo.local/track/RPN-20261106-001');

        $response->assertStatus(200);
        $response->assertSee('data-global-starfield', false);
        $response->assertSee('SAT-LINK // ONLINE');
        $response->assertSee('fc-spacex-frame', false);
        $response->assertDontSee('Demo:');
    }

    public function test_admin_system_settings_uses_production_mail_log_labels(): void
    {
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();

        $response = $this->actingAs($admin, 'admin')
            ->withSession(['admin_two_factor_verified' => true])
            ->get('http://admin.fastcargo.local/settings');

        $response->assertStatus(200);
        $response->assertSee('value="log"', false);
        $response->assertSee('System Log');
        $response->assertDontSee('Local Log');
        $response->assertDontSee('local log driver');
    }
}
