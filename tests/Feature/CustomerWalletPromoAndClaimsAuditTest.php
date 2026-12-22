<?php

namespace Tests\Feature;

use App\Jobs\SendSettledShipmentDocumentsJob;
use App\Jobs\SendWhatsAppNotification;
use App\Mail\SettledShipmentDocumentsMail;
use App\Modules\Customer\Livewire\BookingWizard;
use App\Modules\Customer\Services\CustomerDashboardMetricsService;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\PromoCode;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\CustomerCreditWalletService;
use App\Modules\Shared\Services\Documents\ShipmentDocumentGenerator;
use App\Modules\Shared\Services\ExchangeRateService;
use App\Modules\Shared\Services\HubQualityScorecard;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerWalletPromoAndClaimsAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureTestMerchant();
        Http::fake(['*' => Http::response([], 503)]);
        Queue::fake();
        $this->seed();
    }

    public function test_domestic_checkout_applies_promo_and_wallet_and_reconciles_invoice_and_spend(): void
    {
        $customer = User::factory()->create(['user_type' => 'RETAIL_CUSTOMER', 'status' => 'ACTIVE']);
        app(CustomerCreditWalletService::class)->credit($customer->id, $this->booking($customer)->id, 2500, 'Test refund');
        PromoCode::create(['code' => 'AUDIT20', 'discount_type' => 'PERCENT', 'discount_value' => 20]);

        $wizard = Livewire::actingAs($customer->fresh(), 'customer')
            ->test(BookingWizard::class)
            ->call('setOriginCoordinates', -6.1200, 106.8500, 'North Jakarta Depot', 'ID')
            ->call('setDestinationCoordinates', -6.2200, 106.9200, 'East Jakarta Store', 'ID')
            ->set('serviceTier', 'REGULAR')
            ->call('nextStep')
            ->assertSet('currentStep', 2)
            ->set('hsCode', '8471.30')
            ->set('cargoType', 'GENERAL_CARGO')
            ->set('declaredValue', 1200000)
            ->set('items', [[
                'item_name' => 'Retail Parcels',
                'package_type' => 'CARTON',
                'quantity' => 2,
                'weight_kg' => 15,
                'length_cm' => -1,
                'width_cm' => -1,
                'height_cm' => -1,
            ]])
            ->call('proceedToPayment')
            ->assertHasErrors(['items.0.length_cm' => 'min', 'items.0.width_cm' => 'min', 'items.0.height_cm' => 'min'])
            ->assertSet('createdBookingId', null)
            ->set('items.0.length_cm', 40)
            ->set('items.0.width_cm', 30)
            ->set('items.0.height_cm', 20)
            ->set('recipientEmail', 'receiver@example.com')
            ->set('recipientPhone', '+628123456789')
            ->set('promoCode', 'AUDIT20')
            ->call('applyPromoCode')
            ->set('applyCreditWallet', true)
            ->assertSet('applyCreditWallet', true)
            ->call('proceedToPayment')
            ->assertHasNoErrors()
            ->assertSet('currentStep', 3);

        $booking = OpsCargoBooking::findOrFail($wizard->get('createdBookingId'));
        $invoice = AdmInvoice::findOrFail($wizard->get('createdInvoiceId'));
        $this->assertSame('receiver@example.com', $booking->recipient_email);
        $this->assertSame('+628123456789', $booking->recipient_phone);
        $this->assertSame($booking->id, $invoice->cargo_booking_id);
        $this->assertSame('AUDIT20', $invoice->promo_code);
        $net = (float) $invoice->total_invoice_amount;
        $discount = (float) $invoice->promo_discount_idr;
        $gross = (float) $wizard->get('grandTotal');
        $this->assertSame(round($gross * 0.2, 2), $discount);
        $this->assertSame(2500.0, (float) $invoice->credit_used_idr);
        $unroundedNet = round($gross - $discount - 2500, 2);
        $this->assertSame(round($unroundedNet), $net);
        $this->assertSame(round($net - $unroundedNet, 2), (float) $invoice->rounding_adjustment_idr);
        $this->assertSame(0.0, (float) $customer->fresh()->credit_balance_idr);
        $this->assertDatabaseHas('customer_credit_ledgers', ['cargo_booking_id' => $booking->id, 'entry_type' => 'CHECKOUT_DEBIT', 'amount_idr' => -2500]);

        $invoice->update(['payment_status' => AdmInvoice::STATUS_PAID_SETTLED, 'paid_at' => now()]);
        $this->actingAs($customer->fresh(), 'customer')->withSession(['locale' => 'en']);
        $formatter = app(ExchangeRateService::class);
        $web = $this->get(route('customer.invoices.show', $invoice))->assertOk()->assertSee('AUDIT20');
        foreach ([$gross, $discount, 2500, $net] as $amount) {
            $web->assertSee($formatter->convertFromIdr($amount, 'IDR')['formatted']);
        }
        $pdf = view('pdf.commercial-invoice', ['invoice' => $invoice])->render();
        foreach ([$gross, $discount, 2500, $net] as $amount) {
            $this->assertStringContainsString('IDR '.number_format($amount, 2, ',', '.'), $pdf);
        }
        $this->get(route('customer.invoices.pdf', $invoice))->assertOk()->assertHeader('content-type', 'application/pdf');

        foreach (['customer.dashboard', 'customer.profile.show', 'customer.invoices.index'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('Credit Wallet')->assertSee('CHECKOUT DEBIT');
        }
        $dashboard = app(CustomerDashboardMetricsService::class)->buildFor($customer->fresh(), 'IDR');
        $this->assertSame($net + 2500, $dashboard['kpis']['monthly_spend']['amount_idr']);
    }

    public function test_preferences_control_whatsapp_and_settlement_email(): void
    {
        Mail::fake();
        $customer = $this->customer();
        $customer->update(['phone' => '+628123456789']);
        $booking = $this->booking($customer);
        $invoice = $this->invoice($booking, AdmInvoice::STATUS_PAID_SETTLED);

        $this->actingAs($customer, 'customer')->withHeader('Sec-Fetch-Site', 'same-origin');
        $this->putJson(route('customer.notifications.preferences'), ['email' => false, 'whatsapp' => false])
            ->assertOk()->assertJsonPath('notification_preferences.email', false)->assertJsonPath('notification_preferences.whatsapp', false);
        WaNotificationService::notifyBookingCreated($booking->fresh(), $invoice);
        SendSettledShipmentDocumentsJob::dispatchForInvoice($invoice);
        (new SendSettledShipmentDocumentsJob($invoice->id))->handle(app(ShipmentDocumentGenerator::class));
        Mail::assertNothingSent();
        Queue::assertNotPushed(SendWhatsAppNotification::class);

        $this->putJson(route('customer.notifications.preferences'), ['email' => true, 'whatsapp' => true])
            ->assertOk()->assertJsonPath('notification_preferences.email', true)->assertJsonPath('notification_preferences.whatsapp', true);
        WaNotificationService::notifyBookingCreated($booking->fresh(), $invoice);
        SendSettledShipmentDocumentsJob::dispatchForInvoice($invoice);
        (new SendSettledShipmentDocumentsJob($invoice->id))->handle(app(ShipmentDocumentGenerator::class));
        Mail::assertSent(SettledShipmentDocumentsMail::class, fn ($mail) => $mail->hasTo($customer->email));
        Queue::assertPushed(SendWhatsAppNotification::class, fn ($job) => $job->contextTag === 'booking_created');
        Queue::assertPushed(SendWhatsAppNotification::class, fn ($job) => $job->contextTag === 'settled_documents');
    }

    public function test_cancelling_unpaid_booking_cancels_every_leg_and_invoice(): void
    {
        $customer = $this->customer();
        $booking = $this->booking($customer);
        $invoice = $this->invoice($booking, AdmInvoice::STATUS_UNPAID);
        foreach ([OpsShipmentLeg::TYPE_FIRST_MILE, OpsShipmentLeg::TYPE_LAST_MILE] as $index => $type) {
            $booking->shipmentLegs()->create([
                'sequence_order' => $index + 1,
                'leg_type' => $type,
                'from_hub_id' => 'IDJKT',
                'to_hub_id' => 'IDJKT',
                'transport_mode' => 'TRUCK',
                'status' => OpsShipmentLeg::STATUS_PENDING,
            ]);
        }

        $this->actingAs($customer, 'customer')->withHeader('Sec-Fetch-Site', 'same-origin')
            ->delete(route('customer.bookings.cancel', $booking))->assertRedirect()->assertSessionHas('success');
        $this->assertSame(OpsCargoBooking::STATUS_CANCELLED, $booking->fresh()->cargo_status);
        $this->assertSame(AdmInvoice::STATUS_CANCELLED, $invoice->fresh()->payment_status);
        $this->assertSame([OpsShipmentLeg::STATUS_CANCELLED, OpsShipmentLeg::STATUS_CANCELLED], $booking->shipmentLegs()->pluck('status')->all());
    }

    public function test_delivered_rating_reaches_operator_scorecard_and_refund_blocks_repeat_claim(): void
    {
        Notification::fake();
        $customer = $this->customer();
        $booking = $this->booking($customer, OpsCargoBooking::STATUS_DELIVERED);
        $invoice = $this->invoice($booking, AdmInvoice::STATUS_PAID_SETTLED);
        $scorecard = app(HubQualityScorecard::class);
        $ratingCount = (int) $scorecard->summarize('ID')->firstWhere('id', 'IDJKT')?->ratings;

        $this->actingAs($customer, 'customer')->withHeader('Sec-Fetch-Site', 'same-origin');
        $this->post(route('customer.bookings.rating', $booking), ['rating' => 4])->assertRedirect()->assertSessionHasNoErrors();
        $hub = $scorecard->summarize('ID')->firstWhere('id', 'IDJKT');
        $this->assertSame($ratingCount + 1, (int) $hub->ratings);
        $this->get(route('customer.bookings.show', $booking))->assertOk();

        $claims = route('customer.bookings.claims.store', $booking);
        $claim = ['category' => 'BILLING', 'description' => 'Incorrect charge on commercial invoice.'];
        $this->post($claims, $claim)->assertRedirect()->assertSessionHas('success');
        $this->postJson($claims, $claim)->assertUnprocessable()->assertJsonValidationErrors('category');
        $invoice->update(['payment_status' => AdmInvoice::STATUS_REFUNDED]);
        $this->postJson($claims, $claim)->assertUnprocessable()->assertJsonValidationErrors('category');
        $this->assertSame(1, $booking->customerClaims()->count());

        $operator = User::where('email', 'operator.id@fastcargo.com')->firstOrFail();
        $this->actingAs($operator, 'operator')->get(route('operator.dashboard'))->assertOk()
            ->assertSee('Hub Quality Scorecard')->assertSee(number_format($hub->score, 1).'/5 ('.$hub->ratings.')');
    }

    public function test_login_preserves_manual_timezone_and_validation_is_indonesian(): void
    {
        $customer = $this->customer();
        $customer->update(['timezone' => 'Asia/Makassar']);
        $this->withHeader('Sec-Fetch-Site', 'same-origin')->post(route('customer.login'), [
            'email' => $customer->email,
            'password' => 'password',
            'browser_timezone' => 'Asia/Singapore',
        ])->assertRedirect(route('customer.dashboard'));
        $this->assertAuthenticatedAs($customer, 'customer');
        $this->assertSame('Asia/Makassar', $customer->fresh()->timezone);

        $this->withHeader('Sec-Fetch-Site', 'same-origin')->withSession(['locale' => 'id'])
            ->postJson(route('customer.bookings.rating', $this->booking($customer)), ['rating' => 6])
            ->assertUnprocessable()->assertJsonValidationErrors('rating')
            ->assertJsonPath('errors.rating.0', __('validation.between.numeric', ['attribute' => 'rating', 'min' => 1, 'max' => 5], 'id'));
    }

    private function customer(): User
    {
        return User::where('email', 'customer@example.com')->firstOrFail();
    }

    private function booking(User $customer, string $status = OpsCargoBooking::STATUS_BOOKED): OpsCargoBooking
    {
        return $customer->bookings()->create([
            'tracking_number' => 'RPN-'.Str::upper(Str::random(12)),
            'booking_type' => 'RETAIL_LCL',
            'origin_hub_id' => 'IDJKT',
            'destination_hub_id' => 'IDJKT',
            'cargo_type' => 'GENERAL_CARGO',
            'cargo_status' => $status,
            'total_weight_kg' => 20,
            'total_volume_cbm' => 0.2,
            'declared_goods_value' => 100000,
        ]);
    }

    private function invoice(OpsCargoBooking $booking, string $status): AdmInvoice
    {
        return $booking->invoices()->create([
            'invoice_number' => 'INV-'.Str::upper(Str::random(12)),
            'user_id' => $booking->shipper_id,
            'total_invoice_amount' => 40000,
            'currency' => 'IDR',
            'due_date' => now()->addWeek()->toDateString(),
            'payment_status' => $status,
            'paid_at' => $status === AdmInvoice::STATUS_PAID_SETTLED ? now() : null,
        ]);
    }
}
