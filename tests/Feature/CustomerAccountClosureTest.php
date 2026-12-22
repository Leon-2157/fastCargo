<?php

namespace Tests\Feature;

use App\Modules\Customer\Services\CustomerPrivacyService;
use App\Modules\Shared\Models\AdmCorporateCreditLedger;
use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\CustomerCreditWalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class CustomerAccountClosureTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirmed_closure_posts_a_single_internal_credit_visible_in_finance(): void
    {
        $this->seed();
        Http::fake(['*' => Http::response([], 503)]);
        $customer = $this->customer('12550.25');
        $email = $customer->email;
        $profile = route('customer.profile.show');
        $closure = route('customer.profile.anonymize');
        $this->actingAs($customer, 'customer')->withSession(['locale' => 'en'])
            ->withHeader('Sec-Fetch-Site', 'same-origin');
        $this->get($profile)->assertOk()->assertSee('internal ledger')->assertSee('bank transfer or payout');
        $this->from($profile)->post($closure, ['password' => 'password'])
            ->assertRedirect($profile)->assertSessionHasErrors('confirm_deletion');
        $this->assertDatabaseCount('adm_corporate_credit_ledgers', 0);

        $this->post($closure, ['password' => 'password', 'confirm_deletion' => '1'])
            ->assertRedirect(route('customer.login'));
        $this->assertGuest('customer');
        $this->assertSame('0.00', $customer->fresh()->credit_balance_idr);
        $this->assertSame('INACTIVE', $customer->fresh()->status);
        $this->assertNotNull($customer->fresh()->anonymized_at);
        $this->assertSame([], app(CustomerPrivacyService::class)->anonymize($customer));

        $credit = AdmCorporateCreditLedger::sole();
        $this->assertSame($customer->id, $credit->user_id);
        $this->assertSame('12550.25', $credit->amount_idr);
        $this->assertDatabaseHas('customer_credit_ledgers', [
            'id' => $credit->wallet_debit_id, 'user_id' => $customer->id,
            'amount_idr' => '-12550.25', 'balance_after_idr' => '0.00', 'cargo_booking_id' => null,
        ]);
        $this->assertDatabaseCount('customer_credit_ledgers', 1);
        $this->assertDatabaseMissing('payment_transactions', ['payer_user_id' => $customer->id]);

        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();
        $this->actingAs($admin, 'admin')->withSession(['locale' => 'en'])
            ->get(route('admin.finance.index', ['tab' => 'corporate-credits']))
            ->assertOk()->assertSee('Corporate Credit Ledger')->assertSee($customer->id)
            ->assertSee($credit->wallet_debit_id)->assertSee('12.550,25')->assertDontSee($email);
    }

    public function test_pending_external_refund_and_open_review_block_closure_until_resolved(): void
    {
        $this->seed();
        $customer = $this->customer('300.50');
        $booking = $this->booking($customer);
        $incident = OpsIncidentEscalation::create([
            'cargo_booking_id' => $booking->id, 'incident_ticket_no' => 'CLM-CLOSURE',
            'reported_by_role' => 'CUSTOMER', 'incident_type' => 'CUSTOMER_CLAIM',
            'approval_status' => OpsIncidentEscalation::STATUS_PENDING_REVIEW,
        ]);
        $this->assertClosureBlocked($customer);

        $incident->update(['approval_status' => OpsIncidentEscalation::STATUS_APPROVED_REFUND]);
        $refund = AdmEscrowLedger::create([
            'cargo_booking_id' => $booking->id, 'total_paid_amount' => '450.75',
            'milestone_1_pickup_amount' => 0, 'milestone_2_sailing_amount' => 0, 'milestone_3_delivered_amount' => 0,
            'escrow_status' => AdmEscrowLedger::STATUS_REFUNDED, 'refund_method' => AdmEscrowLedger::REFUND_EXTERNAL,
            'refund_approved_at' => now(), 'approved_refund_amount' => '450.75',
            'refund_transaction_ref' => 'RFND-CLOSURE',
        ]);
        $this->assertClosureBlocked($customer);
        $this->assertSame('pending', $refund->fresh()->refundDisbursementState());

        $refund->update([
            'refunded_at' => now(), 'refunded_amount' => '450.75', 'refund_transfer_reference' => 'BANK-CLOSURE',
        ]);
        app(CustomerPrivacyService::class)->anonymize($customer);
        $this->assertSame('300.50', AdmCorporateCreditLedger::sole()->amount_idr);
        $this->assertSame('450.75', $refund->fresh()->refunded_amount);
        $this->assertSame('recorded', $refund->fresh()->refundDisbursementState());
    }

    public function test_active_shipments_and_outstanding_invoices_leave_credit_untouched(): void
    {
        $this->seed();
        $customer = $this->customer('75.00');
        $booking = $this->booking($customer, OpsCargoBooking::STATUS_BOOKED);
        $this->assertClosureBlocked($customer);

        $booking->update(['cargo_status' => OpsCargoBooking::STATUS_CANCELLED]);
        $booking->invoices()->create([
            'invoice_number' => 'INV-CLOSURE', 'user_id' => $customer->id, 'currency' => 'IDR',
            'total_invoice_amount' => 1000, 'payment_status' => AdmInvoice::STATUS_UNPAID,
            'due_date' => now()->addWeek()->toDateString(),
        ]);
        $this->assertClosureBlocked($customer);
    }

    public function test_nonpositive_balances_do_not_post_and_closed_wallet_rejects_late_credit(): void
    {
        $closed = $this->customer('0.00');
        $negative = $this->customer('-1.25');
        $privacy = app(CustomerPrivacyService::class);
        $privacy->anonymize($closed);
        $privacy->anonymize($negative);
        $this->assertSame('-1.25', $negative->fresh()->credit_balance_idr);

        try {
            app(CustomerCreditWalletService::class)->credit($closed->id, null, 20, 'Late refund');
            $this->fail('A closed wallet must not accept credit.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('credit_wallet', $error->errors());
        }
        $this->assertSame('0.00', $closed->fresh()->credit_balance_idr);
        $this->assertDatabaseCount('customer_credit_ledgers', 0);
        $this->assertDatabaseCount('adm_corporate_credit_ledgers', 0);
    }

    public function test_failure_after_posting_rolls_back_both_entries_and_preserves_account(): void
    {
        $customer = $this->customer('89.35');
        $dispatcher = User::getEventDispatcher();
        User::setEventDispatcher(clone $dispatcher);
        User::updating(function (User $user): void {
            if ($user->isDirty('anonymized_at')) {
                throw new RuntimeException('Simulated closure failure');
            }
        });
        try {
            app(CustomerPrivacyService::class)->anonymize($customer);
            $this->fail('The simulated failure should abort closure.');
        } catch (RuntimeException $error) {
            $this->assertSame('Simulated closure failure', $error->getMessage());
        } finally {
            User::setEventDispatcher($dispatcher);
        }
        $this->assertSame('89.35', $customer->fresh()->credit_balance_idr);
        $this->assertTrue($customer->fresh()->isActive());
        $this->assertNull($customer->fresh()->anonymized_at);
        $this->assertDatabaseCount('customer_credit_ledgers', 0);
        $this->assertDatabaseCount('adm_corporate_credit_ledgers', 0);
    }

    private function assertClosureBlocked(User $customer): void
    {
        try {
            app(CustomerPrivacyService::class)->anonymize($customer);
            $this->fail('An unresolved obligation should block closure.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('anonymize', $error->errors());
        }
        $this->assertSame($customer->credit_balance_idr, $customer->fresh()->credit_balance_idr);
        $this->assertNull($customer->fresh()->anonymized_at);
        $this->assertDatabaseCount('customer_credit_ledgers', 0);
        $this->assertDatabaseCount('adm_corporate_credit_ledgers', 0);
    }

    private function customer(string $balance): User
    {
        return User::factory()->create([
            'user_type' => 'RETAIL_CUSTOMER', 'status' => 'ACTIVE', 'credit_balance_idr' => $balance,
        ]);
    }

    private function booking(User $customer, string $status = OpsCargoBooking::STATUS_FAILED): OpsCargoBooking
    {
        return $customer->bookings()->create([
            'tracking_number' => 'CLOSE-'.Str::upper(Str::random(12)), 'booking_type' => 'RETAIL_LCL',
            'origin_hub_id' => 'IDJKT', 'destination_hub_id' => 'IDJKT', 'cargo_type' => 'GENERAL_CARGO',
            'cargo_status' => $status, 'total_weight_kg' => 20, 'total_volume_cbm' => 0.2, 'declared_goods_value' => 100000,
        ]);
    }
}
