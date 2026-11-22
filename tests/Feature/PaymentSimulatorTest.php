<?php

namespace Tests\Feature;

use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentSimulatorTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'id' => fake()->uuid(),
            'name' => 'Security Admin',
            'email' => 'admin.sec@fastcargo.test',
            'username' => 'secadmin',
            'password' => Hash::make('AdminPass123!'),
            'user_type' => 'ADMIN_USER',
            'status' => 'ACTIVE',
            'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
            'two_factor_enabled_at' => now(),
        ]);
    }

    private function asAdmin(): static
    {
        return $this->withSession(['admin_two_factor_verified' => true])
            ->actingAs($this->admin, 'admin');
    }

    private function makePort(string $id, string $name, string $city, string $country, float $lat, float $lng): Port
    {
        return Port::create([
            'id' => $id,
            'name' => $name,
            'city' => $city,
            'country_code' => $country,
            'port_type' => 'SEA',
            'latitude' => $lat,
            'longitude' => $lng,
        ]);
    }

    public function test_admin_settings_uses_clean_direct_merchant_payment_gateway(): void
    {
        $response = $this->asAdmin()
            ->get('http://admin.fastcargo.local/settings');

        $response->assertStatus(200);
        $response->assertSee('Direct QRIS Gateway');
        $response->assertSee('Merchant Static QR');
        $response->assertSee('Merchant Identity Preview');
        $response->assertSee('Mobile Notification Webhook Listener');
        $response->assertSee('payg_qris_static_payload');
        $response->assertSee('payg_webhook_url');
        $response->assertDontSee('Active Gateway Engine');
        $response->assertDontSee('id="tab-simulator"', false);
        $response->assertDontSee('id="tab-sobpay"', false);
        $response->assertDontSee('modalLiveTestSgpay');
    }

    public function test_admin_detail_views_render_cleanly_without_500_errors(): void
    {
        $customer = User::create([
            'id' => Str::uuid()->toString(),
            'name' => 'PT Nusantara Shipping',
            'username' => 'nusantara_ship',
            'email' => 'ship@nusantara.test',
            'password' => Hash::make('Secret123!'),
            'user_type' => 'RETAIL_CUSTOMER',
            'status' => 'ACTIVE',
        ]);

        $origin = $this->makePort('IDJKT', 'Tanjung Priok', 'Jakarta', 'ID', -6.10, 106.88);
        $dest = $this->makePort('SGSIN', 'Port of Singapore', 'Singapore', 'SG', 1.26, 103.82);
        $route = Route::create([
            'id' => Str::uuid()->toString(),
            'origin_port_id' => $origin->id,
            'destination_port_id' => $dest->id,
            'transport_mode' => 'SEA',
            'transit_time_days' => 2,
            'base_rate' => 12000000,
        ]);

        $booking = OpsCargoBooking::create([
            'id' => Str::uuid()->toString(),
            'tracking_number' => 'RPN-DETAIL-001',
            'shipper_id' => $customer->id,
            'route_id' => $route->id,
            'booking_type' => 'RETAIL_LCL',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 1000,
            'total_volume_cbm' => 10,
            'declared_goods_value' => 50000000,
            'currency' => 'IDR',
            'cargo_status' => 'SAILING',
        ]);

        $invoice = AdmInvoice::create([
            'id' => Str::uuid()->toString(),
            'invoice_number' => 'INV-DETAIL-001',
            'user_id' => $customer->id,
            'cargo_booking_id' => $booking->id,
            'total_invoice_amount' => 12000000,
            'currency' => 'IDR',
            'due_date' => now()->addDays(30),
            'payment_status' => 'UNPAID',
        ]);

        $operatorUser = User::create([
            'id' => Str::uuid()->toString(),
            'name' => 'Port Officer',
            'username' => 'officer01',
            'email' => 'officer@fastcargo.test',
            'password' => Hash::make('Secret123!'),
            'user_type' => 'OPERATOR_USER',
            'status' => 'ACTIVE',
        ]);
        $operatorProfile = OpsOperatorProfile::create([
            'id' => Str::uuid()->toString(),
            'user_id' => $operatorUser->id,
            'employee_id' => 'EMP-001',
            'assigned_hub_id' => 'IDJKT',
            'operator_role' => 'HARBOR_MASTER',
            'security_clearance_level' => 3,
            'shift_status' => 'ON_DUTY',
        ]);

        $incident = OpsIncidentEscalation::create([
            'id' => Str::uuid()->toString(),
            'incident_ticket_no' => 'INC-DETAIL-001',
            'cargo_booking_id' => $booking->id,
            'reporter_operator_id' => $operatorProfile->id,
            'incident_type' => 'WEATHER_DELAY',
            'requested_amount' => 1500000,
            'approval_status' => 'PENDING_REVIEW',
            'admin_notes' => 'Heavy swell at Sunda Strait.',
            'sla_response_minutes' => 45,
        ]);

        $this->asAdmin()
            ->get("http://admin.fastcargo.local/users/{$customer->id}")
            ->assertStatus(200)
            ->assertSee('PT Nusantara Shipping');

        $this->asAdmin()
            ->get("http://admin.fastcargo.local/invoices/{$invoice->id}")
            ->assertStatus(200)
            ->assertSee('INV-DETAIL-001');

        $this->asAdmin()
            ->get("http://admin.fastcargo.local/incidents/{$incident->id}")
            ->assertStatus(200)
            ->assertSee('INC-DETAIL-001');
    }

    public function test_admin_cannot_suspend_or_block_own_account(): void
    {
        $response = $this->asAdmin()
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://admin.fastcargo.local/users/{$this->admin->id}/suspend");

        $response->assertRedirect();
        $response->assertSessionHas('error');

        $this->admin->refresh();
        $this->assertSame('ACTIVE', $this->admin->status);
    }

    public function test_manual_invoice_mark_paid_and_sequential_escrow_release_execute_revenue_split(): void
    {
        $customer = User::create([
            'id' => Str::uuid()->toString(),
            'name' => 'Shipper One',
            'username' => 'shipper_one',
            'email' => 'shipper@one.test',
            'password' => Hash::make('Secret123!'),
            'user_type' => 'RETAIL_CUSTOMER',
            'status' => 'ACTIVE',
        ]);

        $origin = $this->makePort('IDSUB', 'Tanjung Perak', 'Surabaya', 'ID', -7.19, 112.73);
        $dest = $this->makePort('MYPKG', 'Port Klang', 'Klang', 'MY', 3.00, 101.40);
        $route = Route::create([
            'id' => Str::uuid()->toString(),
            'origin_port_id' => $origin->id,
            'destination_port_id' => $dest->id,
            'transport_mode' => 'SEA',
            'transit_time_days' => 3,
            'base_rate' => 10000000,
        ]);

        $booking = OpsCargoBooking::create([
            'id' => Str::uuid()->toString(),
            'tracking_number' => 'RPN-ESCROW-001',
            'shipper_id' => $customer->id,
            'route_id' => $route->id,
            'booking_type' => 'RETAIL_LCL',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 500,
            'total_volume_cbm' => 4,
            'declared_goods_value' => 25000000,
            'currency' => 'IDR',
            'cargo_status' => 'BOOKED',
        ]);

        $invoice = AdmInvoice::create([
            'id' => Str::uuid()->toString(),
            'invoice_number' => 'INV-MANUAL-001',
            'user_id' => $customer->id,
            'cargo_booking_id' => $booking->id,
            'total_invoice_amount' => 10000000,
            'currency' => 'IDR',
            'due_date' => now()->addDays(14),
            'payment_status' => 'UNPAID',
        ]);

        // 1. Mark invoice paid manually
        $this->asAdmin()
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://admin.fastcargo.local/invoices/{$invoice->id}/mark-paid")
            ->assertRedirect()
            ->assertSessionHas('success');

        $invoice->refresh();
        $this->assertSame('PAID_SETTLED', $invoice->payment_status);

        $escrow = AdmEscrowLedger::where('cargo_booking_id', $booking->id)->first();
        $this->assertNotNull($escrow);
        $this->assertEquals(10000000, (float) $escrow->total_paid_amount);

        // 2. Attempting Milestone 2 before Milestone 1 is blocked
        $this->asAdmin()
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://admin.fastcargo.local/finance/escrow/{$escrow->id}/release", ['milestone' => 2])
            ->assertRedirect()
            ->assertSessionHas('warning');

        $escrow->refresh();
        $this->assertNull($escrow->milestone_2_released_at);

        // 3. Release M1 -> M2 -> M3 in sequence
        foreach ([1, 2, 3] as $m) {
            $this->asAdmin()
                ->withHeader('Sec-Fetch-Site', 'same-origin')
                ->post("http://admin.fastcargo.local/finance/escrow/{$escrow->id}/release", ['milestone' => $m])
                ->assertRedirect()
                ->assertSessionHas('success');
        }

        $escrow->refresh();
        $this->assertSame('FULLY_SETTLED', $escrow->escrow_status);

        // Verify 12% / 78% / 10% revenue split recorded in adm_revenue_splits
        $this->assertDatabaseHas('adm_revenue_splits', [
            'cargo_booking_id' => $booking->id,
            'platform_fee_amount' => 1200000.00,
            'operator_share_amount' => 7800000.00,
            'tax_and_port_dues' => 1000000.00,
        ]);
    }
}
