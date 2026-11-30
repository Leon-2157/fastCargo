<?php

namespace Tests\Feature;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Models\ComplianceRule;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\SystemAnnouncement;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\Escrow\EscrowHoldService;
use App\Modules\Shared\Services\Escrow\EscrowReleaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminGovernanceSettingsAndFinanceAuditTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_URL = 'http://admin.fastcargo.local';

    public function test_announcements_use_admin_timezone_in_the_form_and_utc_in_storage(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();
        $admin->update(['timezone' => 'Asia/Jakarta']);
        $url = self::ADMIN_URL.'/governance/announcements';
        $fields = [
            'title' => 'Hub receipt scheduled',
            'message' => 'New schedule is available.',
            'severity' => 'INFO',
            'target_audience' => 'ALL',
            'starts_at' => '2026-11-27T16:00',
            'ends_at' => '2026-11-27T17:00',
            'is_active' => 1,
        ];

        $this->actingAs($admin, 'admin')->withHeader('Sec-Fetch-Site', 'same-origin')->from($url);
        $this->post($url, $fields)->assertRedirect($url)->assertSessionHasNoErrors();
        $announcement = SystemAnnouncement::where('title', $fields['title'])->sole();
        $this->assertDatabaseHas('system_announcements', [
            'id' => $announcement->id, 'starts_at' => '2026-11-27 09:00:00',
            'ends_at' => '2026-11-27 10:00:00', 'created_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('adm_immutable_audit_trails', ['action' => 'GOVERNANCE_ENTRY_CREATED', 'target_id' => $announcement->id]);
        $this->get($url)->assertOk()->assertSee('2026-11-27T16:00');
        $this->put($url.'/'.$announcement->id, [...$fields, 'ends_at' => '2026-11-27T15:00'])
            ->assertSessionHasErrors('ends_at')->assertSessionHasInput('_modal', 'governanceEditModal');
        $this->withCookie('fastcargo_admin_session', session()->getId())
            ->get($url)->assertOk()->assertSee('data-fc-reopen="1"', false)->assertSee('2026-11-27T15:00');
    }

    public function test_blocking_customs_rule_clears_previous_document_requirement(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();
        $rule = ComplianceRule::create([
            'keyword' => 'test customs item', 'action' => 'WARN_REQUIRE_DOC',
            'required_doc_type' => 'MSDS', 'reason' => 'Supporting documentation required', 'is_active' => true,
        ]);
        $this->actingAs($admin, 'admin')->withHeader('Sec-Fetch-Site', 'same-origin')
            ->put(self::ADMIN_URL.'/customs/rules/'.$rule->id, [
                'keyword' => $rule->keyword, 'action' => 'BLOCK', 'required_doc_type' => 'MSDS',
                'reason' => 'Restricted cargo', 'is_active' => true,
            ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('compliance_rules', ['id' => $rule->id, 'action' => 'BLOCK', 'required_doc_type' => null]);
        $this->assertDatabaseHas('adm_immutable_audit_trails', ['action' => 'CUSTOMS_ENTRY_UPDATED', 'target_id' => $rule->id]);
    }

    public function test_settings_require_balanced_percentages_and_drive_escrow_amounts(): void
    {
        $this->seed();
        Http::fake();
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();
        $this->actingAs($admin, 'admin')->withHeader('Sec-Fetch-Site', 'same-origin');
        $this->putJson(self::ADMIN_URL.'/settings', [
            'platform_fee_percent' => 30,
            'operator_pool_percent' => 78,
            'port_dues_percent' => 10,
        ])->assertUnprocessable()->assertJsonValidationErrors('platform_fee_percent');

        $this->assertDatabaseMissing('adm_system_settings', ['key' => 'platform_fee_percent', 'value' => '30']);
        $this->putJson(self::ADMIN_URL.'/settings', [
            'platform_fee_percent' => 14.25,
            'operator_pool_percent' => 80.75,
            'port_dues_percent' => 5,
            'escrow_milestone_1_percent' => 12.5,
            'escrow_milestone_2_percent' => 37.5,
            'escrow_milestone_3_percent' => 50,
            'custom_ai_provider_name' => 'Audit model',
        ])->assertOk()->assertJsonPath('success', true);
        $this->assertDatabaseHas('adm_system_settings', ['key' => 'platform_fee_percent', 'value' => '14.25', 'type' => 'float']);
        $this->assertDatabaseHas('adm_system_settings', ['key' => 'custom_ai_provider_name', 'value' => 'Audit model']);
        $this->assertDatabaseHas('adm_immutable_audit_trails', ['action' => 'SYSTEM_SETTINGS_UPDATED', 'actor_id' => $admin->id]);

        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $booking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-ESCROW-PERCENTAGES', 'shipper_id' => $customer->id,
            'origin_hub_id' => 'IDJKT', 'destination_hub_id' => 'SGSIN', 'cargo_status' => 'BOOKED',
            'cargo_type' => 'GENERAL_CARGO', 'total_weight_kg' => 10, 'total_volume_cbm' => 1,
            'declared_goods_value' => 25000,
        ]);
        $invoice = $booking->invoices()->create([
            'invoice_number' => 'INV-ESCROW-PERCENTAGES', 'base_freight_amount' => 10000,
            'insurance_amount' => 0, 'handling_fee_amount' => 0, 'tax_amount' => 0,
            'total_invoice_amount' => 10000, 'payment_status' => AdmInvoice::STATUS_PAID_SETTLED,
            'due_date' => now()->addDay(),
        ]);
        $escrow = app(EscrowHoldService::class)->fundEscrowFromPaidInvoice($invoice);
        $this->assertSame('1250.00', $escrow->milestone_1_pickup_amount);
        $this->assertSame('3750.00', $escrow->milestone_2_sailing_amount);
        $this->assertSame('5000.00', $escrow->milestone_3_delivered_amount);

        $split = app(EscrowReleaseService::class)->executeRevenueSplit($booking, 10000);
        $this->assertEquals(1425, (float) $split->platform_fee_amount);
        $this->assertEquals(8075, (float) $split->operator_share_amount);
        $this->assertEquals(500, (float) $split->tax_and_port_dues);
    }

    public function test_secret_is_masked_and_reveal_requires_the_admin_password_and_audit(): void
    {
        $this->seed();
        Http::fake();
        AdmSystemSetting::set('payg_secret', 'local-validation-fixture');
        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();
        $this->actingAs($admin, 'admin')->withHeader('Sec-Fetch-Site', 'same-origin');
        $this->get(self::ADMIN_URL.'/settings?tab=payment')->assertOk()->assertDontSee('local-validation-fixture');

        $url = self::ADMIN_URL.'/settings/payment/reveal-secret';
        $this->postJson($url, ['password' => 'incorrect'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertDatabaseMissing('adm_immutable_audit_trails', ['action' => 'PAYG_SECRET_REVEALED']);
        $this->postJson($url, ['password' => 'password'])
            ->assertOk()->assertJsonPath('secret', 'local-validation-fixture')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseHas('adm_immutable_audit_trails', [
            'actor_id' => $admin->id, 'action' => 'PAYG_SECRET_REVEALED', 'before' => null, 'after' => null,
        ]);
    }
}
