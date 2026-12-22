<?php

namespace Tests\Feature;

use App\Modules\Customer\Livewire\BookingWizard;
use App\Modules\Customer\Services\BookingOrderService;
use App\Modules\Customer\Services\BulkBookingImportService;
use App\Modules\Customer\Services\HubBookingQuote;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\BookingCustomsDocument;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\CustomerCreditWalletService;
use App\Modules\Shared\Services\UnpaidBookingExpirationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CustomsDocumentPrerequisiteTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Notification::fake();
        Queue::fake();
        Storage::fake('local');
        config(['app.operator_ip_whitelist_enabled' => false, 'pilot.enabled' => false]);
        $this->seed();
        $this->configureTestMerchant();
        $this->customer = User::whereEmail('customer@example.com')->sole();
        $this->operator = User::whereEmail('operator.id@fastcargo.com')->sole();
    }

    public function test_unpaid_review_is_scoped_and_does_not_grant_operational_access(): void
    {
        [$booking, $invoice] = $this->book();
        // Use a whole-rupiah invoice fixture; amount calculation belongs to PayG.
        $invoice->update(['total_invoice_amount' => 1_450_000]);
        $customerUrl = 'http://customer.fastcargo.local/bookings/'.$booking->id;
        $operatorUrl = 'http://operator.fastcargo.local/bookings/'.$booking->id;
        $invoiceUrl = 'http://customer.fastcargo.local/invoices/'.$invoice->id;

        $this->actingAs($this->customer, 'customer')->get($customerUrl)->assertOk()->assertSee('Missing — upload required');
        $this->get($invoiceUrl)->assertOk()->assertSee('Document verification required')->assertDontSee('id="qrisLiveCheckoutPanel"', false);
        $this->postJson($invoiceUrl.'/pay', ['action' => 'regenerate'])->assertUnprocessable()->assertJsonValidationErrors('customs_documents');
        $this->get($invoiceUrl.'/status')->assertJsonPath('documents_block_checkout', true)->assertJsonPath('qris_payload', '');
        $document = $this->upload($booking);

        $foreignDesk = User::whereEmail('operator.th@fastcargo.com')->sole();
        $queueUrl = 'http://operator.fastcargo.local/bookings/customs-review';
        $reviewUrl = $operatorUrl.'/customs/'.$document->id;
        $this->actingAs($foreignDesk, 'operator')->get($queueUrl)->assertOk()->assertDontSee($booking->tracking_number);
        $this->get($reviewUrl)->assertNotFound();
        $this->put($reviewUrl, ['verification_status' => 'VERIFIED'])->assertNotFound();

        $this->actingAs($this->operator, 'operator')->get($queueUrl)->assertOk()->assertSee($booking->tracking_number);
        $this->get($operatorUrl.'/customs')->assertOk()->assertSee('Awaiting review')->assertSee('Request revision');
        $this->get($operatorUrl)->assertNotFound();
        $this->get($reviewUrl)->assertDownload('certificate.pdf');
        $this->put($reviewUrl, ['verification_status' => 'REVISION_REQUIRED', 'reviewer_notes' => 'Include the certificate number.'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->customer, 'customer')->get($customerUrl)->assertOk()->assertSee('Revision required')->assertSee('Include the certificate number.');
        $this->actingAs($this->operator, 'operator')->put($reviewUrl, ['verification_status' => 'VERIFIED'])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($operatorUrl)->assertNotFound();
        $this->assertSame(AdmInvoice::STATUS_UNPAID, $invoice->fresh()->payment_status);
        $this->assertFalse($invoice->paymentTransactions()->exists());
        $this->assertNull($booking->fresh()->actual_pickup_at);

        $this->actingAs($this->customer, 'customer')->get($customerUrl)->assertOk()->assertSee('Continue to checkout');
        $this->get($invoiceUrl)->assertOk()->assertSee('id="qrisLiveCheckoutPanel"', false);
        $this->get($invoiceUrl.'/status')->assertJsonPath('documents_block_checkout', false)->assertJsonPath('qris_available', true);

        $replacement = $this->upload($booking);
        $this->assertSame(PaymentTransaction::STATUS_EXPIRED, $invoice->paymentTransactions()->sole()->payment_status);
        $this->deleteJson($customerUrl.'/customs/'.$replacement->id)->assertUnprocessable()->assertJsonValidationErrors('document');
        $this->get($invoiceUrl.'/status')->assertJsonPath('documents_block_checkout', true)->assertJsonPath('qris_payload', '');
        $this->actingAs($this->operator, 'operator')->putJson($reviewUrl, ['verification_status' => 'VERIFIED'])
            ->assertUnprocessable()->assertJsonValidationErrors('verification_status');
    }

    public function test_payment_window_starts_once_after_review_and_caps_qris_and_auto_cancellation(): void
    {
        $this->freezeSecond();
        [$booking, $invoice] = $this->book();
        $this->assertTrue($invoice->awaiting_customs_review);
        $expirations = app(UnpaidBookingExpirationService::class);
        $invoiceUrl = 'http://customer.fastcargo.local/invoices/'.$invoice->id;
        $document = $this->upload($booking);
        $reviewUrl = 'http://operator.fastcargo.local/bookings/'.$booking->id.'/customs/'.$document->id;

        $this->travel(30)->hours();
        $expirations->cancelAllExpired();
        $this->actingAs($this->customer, 'customer')->get($invoiceUrl.'/status')->assertOk()
            ->assertJsonPath('payment_status', AdmInvoice::STATUS_UNPAID)
            ->assertJsonPath('payment_deadline_at', null)->assertJsonPath('qris_available', false);
        $this->actingAs($this->operator, 'operator')->put($reviewUrl, [
            'verification_status' => 'REVISION_REQUIRED', 'reviewer_notes' => 'Please attach the signed certificate.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue($invoice->fresh()->awaiting_customs_review);

        $this->travel(60)->hours();
        $approvedAt = now();
        $this->put($reviewUrl, ['verification_status' => 'VERIFIED'])->assertRedirect()->assertSessionHasNoErrors();
        $deadline = $approvedAt->copy()->addDay();
        $this->assertEquals($deadline, $expirations->paymentDeadline($invoice->fresh()));

        $this->travelTo($deadline->copy()->subMinute());
        $this->put($reviewUrl, ['verification_status' => 'VERIFIED'])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->customer, 'customer')->get($invoiceUrl)->assertOk()->assertSee('id="qrisLiveCheckoutPanel"', false);
        $this->get($invoiceUrl.'/status')->assertOk()->assertJsonPath('qris_available', true)
            ->assertJsonPath('payment_deadline_at', $deadline->toIso8601String())
            ->assertJsonPath('expires_at', $deadline->toIso8601String());
        $this->assertEquals($approvedAt, $invoice->fresh()->payment_window_started_at);

        $this->travelTo($deadline);
        $expirations->cancelAllExpired();
        $this->assertSame(AdmInvoice::STATUS_CANCELLED, $invoice->fresh()->payment_status);
        $this->assertSame(OpsCargoBooking::STATUS_CANCELLED, $booking->fresh()->cargo_status);
        $this->assertSame(PaymentTransaction::STATUS_EXPIRED, $invoice->paymentTransactions()->sole()->payment_status);
    }

    public function test_zero_balance_cannot_skip_review_and_settles_on_final_approval(): void
    {
        app(CustomerCreditWalletService::class)->credit($this->customer->id, null, 99_000_000, 'Test wallet funding', 'ADMIN_ADJUSTMENT');
        [$booking, $invoice] = $this->book(useCredit: true);
        $this->assertSame(0.0, (float) $invoice->total_invoice_amount);
        $this->assertTrue($invoice->awaiting_customs_review);
        $this->assertSame(AdmInvoice::STATUS_UNPAID, $invoice->payment_status);
        $this->assertNull($booking->escrowLedger);

        $admin = User::where('user_type', 'ADMIN_USER')->firstOrFail();
        $this->actingAs($admin, 'admin')->postJson('http://admin.fastcargo.local/invoices/'.$invoice->id.'/mark-paid')
            ->assertUnprocessable()->assertJsonValidationErrors('customs_documents');

        $document = $this->upload($booking);
        $this->actingAs($this->operator, 'operator')->put('http://operator.fastcargo.local/bookings/'.$booking->id.'/customs/'.$document->id, [
            'verification_status' => 'VERIFIED',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame(AdmInvoice::STATUS_PAID_SETTLED, $invoice->payment_status);
        $this->assertFalse($invoice->awaiting_customs_review);
        $this->assertNotNull($invoice->paid_at);
        $this->assertNotNull($booking->fresh()->escrowLedger);
        $this->assertFalse($invoice->paymentTransactions()->exists());

        $this->travel(25)->hours();
        app(UnpaidBookingExpirationService::class)->cancelAllExpired();
        $this->assertSame(AdmInvoice::STATUS_PAID_SETTLED, $invoice->fresh()->payment_status);
        $this->assertNotSame(OpsCargoBooking::STATUS_CANCELLED, $booking->fresh()->cargo_status);

        $this->actingAs($this->customer, 'customer')->get('http://customer.fastcargo.local/invoices/'.$invoice->id)
            ->assertOk()->assertSee('Payment Settled')->assertSee('Settled via Credit Wallet');
    }

    public function test_legacy_zero_balance_invoice_still_settles_at_checkout(): void
    {
        app(CustomerCreditWalletService::class)->credit($this->customer->id, null, 99_000_000, 'Test wallet funding', 'ADMIN_ADJUSTMENT');
        [$booking, $invoice] = $this->book(useCredit: true);
        $invoice->update(['awaiting_customs_review' => false]);

        $document = $this->upload($booking);
        $this->actingAs($this->operator, 'operator')->put('http://operator.fastcargo.local/bookings/'.$booking->id.'/customs/'.$document->id, [
            'verification_status' => 'VERIFIED',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame(AdmInvoice::STATUS_UNPAID, $invoice->payment_status);
        $this->assertNull($invoice->payment_window_started_at);
        $this->assertNull($booking->fresh()->escrowLedger);

        $this->actingAs($this->customer, 'customer')->get('http://customer.fastcargo.local/invoices/'.$invoice->id)
            ->assertOk()->assertSee('Payment Settled')->assertSee('Settled via Credit Wallet');
        $this->assertSame(AdmInvoice::STATUS_PAID_SETTLED, $invoice->fresh()->payment_status);
    }

    public function test_csv_and_api_bookings_use_the_same_prerequisite_and_pickup_rechecks_it(): void
    {
        $row = $this->cargo();
        $csv = app(BulkBookingImportService::class);
        $preview = $csv->preview([$row]);
        $this->assertSame([], $preview[0]['errors']);
        $this->assertSame(1, $csv->commit($this->customer, $preview));
        $csvBooking = OpsCargoBooking::where('shipper_id', $this->customer->id)->where('cargo_type', 'REEFER_PERISHABLE')->sole();
        $this->actingAs($this->customer, 'customer')->get('http://customer.fastcargo.local/invoices/'.$csvBooking->invoice->id.'/status')
            ->assertJsonPath('documents_block_checkout', true);

        Auth::forgetGuards();
        $token = $this->postJson('/api/login', ['portal' => 'operator', 'login' => $this->operator->email, 'password' => 'password'])
            ->assertOk()->json('data.token');
        Auth::forgetGuards();
        $id = $this->withToken($token)->postJson('/api/shipments', $row + ['shipper_id' => $this->customer->id])
            ->assertCreated()->assertJsonPath('data.customs_documents.required.QUARANTINE', 'MISSING')->json('data.id');
        $booking = OpsCargoBooking::findOrFail($id);
        $booking->invoice->update(['payment_status' => AdmInvoice::STATUS_PAID_SETTLED]);
        $booking->update(['pickup_cycle' => 1, 'ready_for_pickup_at' => now()]);
        Auth::forgetGuards();
        $this->postJson('/api/shipments/'.$id.'/pickup', ['pickup_cycle' => 1, 'outcome' => 'accepted'])
            ->assertUnprocessable()->assertJsonValidationErrors('customs_documents');
        $this->assertNull($booking->fresh()->actual_pickup_at);
    }

    public function test_resumed_wizard_shows_document_prerequisite_and_cannot_generate_qr(): void
    {
        [, $invoice] = $this->book();
        $this->actingAs($this->customer, 'customer')
            ->get('http://customer.fastcargo.local/bookings/create?invoice='.$invoice->id)
            ->assertOk()->assertSee('Document verification required')->assertSee('View document status');
        Livewire::withQueryParams(['invoice' => $invoice->id])->test(BookingWizard::class)
            ->call('regenerateQris')->assertHasErrors('payment');
        $this->assertFalse($invoice->paymentTransactions()->exists());
    }

    private function cargo(): array
    {
        return ['origin_hub' => 'IDJKT', 'destination_hub' => 'SGSIN', 'hs_code' => '6109.10',
            'commodity' => 'Synthetic test cargo', 'cargo_type' => 'REEFER_PERISHABLE', 'service_tier' => 'REGULAR',
            'weight_kg' => 20, 'volume_cbm' => 0.5, 'declared_value_idr' => 100000];
    }

    private function book(bool $useCredit = false): array
    {
        [$from, $to, $plan, $cargo, $item] = app(HubBookingQuote::class)->prepare($this->cargo());

        return app(BookingOrderService::class)->create($this->customer, $from, $to, $plan, $cargo, [$item], useCredit: $useCredit);
    }

    private function upload(OpsCargoBooking $booking): BookingCustomsDocument
    {
        $this->actingAs($this->customer, 'customer')->post('http://customer.fastcargo.local/bookings/'.$booking->id.'/customs', [
            'document_type' => 'QUARANTINE', 'document' => UploadedFile::fake()->create('certificate.pdf', 1, 'application/pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        return $booking->customsDocuments()->orderByDesc('id')->firstOrFail();
    }
}
