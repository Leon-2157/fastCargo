<?php

namespace Tests\Feature;

use App\Modules\Customer\Livewire\BookingWizard;
use App\Modules\Shared\Livewire\AiChatWidget;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use App\Modules\Shared\Services\RoutingEngineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class WizardGeocodingTrackingAiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureTestMerchant();
        $this->seed();
    }

    public function test_booking_wizard_pin_coordinates_snap_to_nearest_hub_and_enforce_express_safety(): void
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();

        $component = Livewire::actingAs($customer, 'customer')
            ->test(BookingWizard::class)
            ->assertSee('Step 1 of 4')
            ->assertSet('originPortId', null)
            ->assertSet('destinationPortId', null)
            ->assertSet('serviceTier', '')
            ->assertSet('plannedLegs', [])
            ->assertSee('Select Pickup &amp; Delivery', false)
            ->assertSee('Enter both addresses first')
            ->assertDontSee('Est. -- Days')
            ->assertDontSee('originPinGeocodeBtn')
            ->assertDontSee('destPinGeocodeBtn')
            ->assertDontSee('originPinMapCanvas')
            ->assertDontSee('destPinMapCanvas')
            ->assertDontSee('Nearest Origin Hub')
            ->assertDontSee('Live Cost Estimate')
            ->call('setOriginCoordinates', 4.6319, 96.8472, 'Takengon Highland Warehouse', 'ID')
            ->call('setDestinationCoordinates', 13.7563, 100.5018, 'Bangkok Trade Hub', 'TH')
            ->assertDontSee('Est. ~5 Days')
            ->assertDontSee('Est. ~2 Days');

        $component->assertSet('originPortId', 'IDBTJ')
            ->assertSet('originExceedsRadius', true);

        // Switching to REGULAR first, then EXPRESS updates route plan to AIR & increases cost
        $component->set('serviceTier', 'REGULAR');
        $regularTotal = (float) $component->get('grandTotal');

        $component->set('serviceTier', 'EXPRESS');
        $expressTotal = (float) $component->get('grandTotal');
        $this->assertGreaterThan($regularTotal, $expressTotal);
        $this->assertContains('AIR', array_column($component->get('plannedLegs'), 'transport_mode'));

        // Step 1 -> Step 2 (Item Details) starts blank with base service estimate only
        $component->call('nextStep')
            ->assertSet('currentStep', 2)
            ->assertSet('hsCode', '')
            ->assertSet('cargoType', '')
            ->assertSet('declaredValue', null)
            ->assertSet('totalWeight', 0.0)
            ->assertSet('totalVolume', 0.0)
            ->assertSee('Cost Estimate')
            ->assertDontSee('Service Tier & Packaging');

        // Submitting blank Step 2 triggers required field validation
        $component->call('proceedToPayment')
            ->assertHasErrors(['cargoType', 'hsCode', 'declaredValue', 'items.0.item_name', 'items.0.package_type', 'items.0.quantity', 'items.0.weight_kg']);

        // EXPRESS + DANGEROUS_GOODS fails safety validation on Step 2 -> Payment transition
        $component->set('hsCode', '8471.30')
            ->set('declaredValue', 15000000)
            ->set('cargoType', 'DANGEROUS_GOODS')
            ->set('items', [[
                'item_name' => 'Lithium Battery Pack',
                'package_type' => 'CARTON',
                'quantity' => 2,
                'weight_kg' => 45,
                'length_cm' => 50,
                'width_cm' => 40,
                'height_cm' => 30,
                'volume_cbm' => 0.12,
                'is_dangerous_good' => true,
            ]])
            ->call('proceedToPayment')
            ->assertHasErrors(['serviceTier']);

        // EXPRESS + heavy weight > 2000 kg fails safety validation on Step 2 -> Payment transition
        $component->set('items', [[
            'item_name' => 'Industrial Turbine',
            'package_type' => 'WOODEN_CRATE',
            'quantity' => 1,
            'weight_kg' => 2500,
            'length_cm' => 100,
            'width_cm' => 100,
            'height_cm' => 100,
            'volume_cbm' => 1.0,
            'is_dangerous_good' => false,
        ]])
            ->set('cargoType', 'GENERAL_CARGO')
            ->call('proceedToPayment')
            ->assertHasErrors(['totalWeightKg']);

        $component->set('pickupInstructions', 'Ask for dock three')->call('switchToRegularTier')
            ->call('openCustomsReview')
            ->assertSee('Step 3 of 4')
            ->call('openPaymentReview')
            ->assertSee('Step 3 of 4')
            ->assertSee('Apply Credit Wallet Balance')
            ->call('proceedToPayment')
            ->assertHasNoErrors()
            ->assertSet('currentStep', 3)
            ->assertSet('isPaid', false)
            ->assertSet('showSuccessModal', false)
            ->assertSee('Step 4 of 4')
            ->assertSee('QRIS Payment')
            ->assertSee('Awaiting Payment');

        $booking = OpsCargoBooking::latest('created_at')->where('origin_hub_id', 'IDBTJ')->firstOrFail();
        $this->assertSame('REGULAR', $booking->service_tier);
        $this->assertSame('Ask for dock three', $booking->pickup_instructions);
        $this->assertSame('Takengon Highland Warehouse', $booking->origin_address);
        $this->assertSame('Bangkok Trade Hub', $booking->destination_address);
        $this->assertGreaterThanOrEqual(4, $booking->shipmentLegs()->count());

        $invoice = AdmInvoice::where('cargo_booking_id', $booking->id)->firstOrFail();
        $quotedAmount = round((float) $component->get('grandTotal'), 2);
        $this->assertSame(round($quotedAmount), (float) $invoice->total_invoice_amount);
        $this->assertSame(round(round($quotedAmount) - $quotedAmount, 2), (float) $invoice->rounding_adjustment_idr);
        $this->assertSame('UNPAID', $invoice->payment_status);

        $component->assertDontSee('Simulate Instant Pay')
            ->assertDontSee('Pay Later (Open Invoice Page)');

        // Refreshing /bookings/create?invoice={id} restores Step 3 without losing active QRIS order
        Livewire::actingAs($customer, 'customer')
            ->withQueryParams(['invoice' => $invoice->id])
            ->test(BookingWizard::class)
            ->assertSet('currentStep', 3)
            ->assertSet('createdInvoiceId', $invoice->id)
            ->assertSet('createdTrackingNumber', $booking->tracking_number)
            ->assertSee('QRIS Payment');

        $original = $invoice->paymentTransactions()->sole();
        Http::fake(['*/api/checkout/create' => Http::response([], 503)]);
        $this->travelTo(Carbon::parse($original->raw_gateway_payload['expires_at']));
        $component->call('pollPaymentStatus')->assertSee('00:00')->assertSee('data-qris-active="0"', false);
        $this->assertSame(1, $invoice->paymentTransactions()->count());

        $component->call('regenerateQris')->assertHasNoErrors()->assertSee('10:00');
        $this->assertSame(PaymentTransaction::STATUS_EXPIRED, $original->fresh()->payment_status);
        $this->assertSame(2, $invoice->paymentTransactions()->count());
        $replacement = $invoice->paymentTransactions()->where('payment_status', PaymentTransaction::STATUS_PENDING)->sole();
        $component->call('regenerateQris')->assertHasNoErrors()->assertSee('10:00')->assertSee('data-qris-active="1"', false);
        $this->assertSame(2, $invoice->paymentTransactions()->count());
        $replacement->update(['payment_status' => PaymentTransaction::STATUS_FAILED]);
        $this->assertFalse(app(PayGPaymentGatewayService::class)->processSettlement($replacement->transaction_ref)['success']);
        $component->call('regenerateQris')->assertHasNoErrors();
        $this->assertSame(3, $invoice->paymentTransactions()->count());
        $pendingTx = PaymentTransaction::where('invoice_id', $invoice->id)->where('payment_status', PaymentTransaction::STATUS_PENDING)->sole();
        $result = app(PayGPaymentGatewayService::class)->processSettlement($pendingTx->transaction_ref);
        $this->assertTrue($result['success']);

        $component->call('pollPaymentStatus')
            ->assertSet('isPaid', true)
            ->assertSet('showSuccessModal', true)
            ->assertSee('Consignment Created Successfully!')
            ->assertSee($booking->tracking_number);

        $this->assertSame('PAID_SETTLED', $invoice->fresh()->payment_status);
    }

    public function test_route_cards_expand_only_for_the_selected_tier_and_reset_when_the_address_changes(): void
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();

        $component = Livewire::actingAs($customer, 'customer')
            ->withQueryParams(['origin' => 'IDBTJ', 'destination' => 'WHSHA', 'tier' => 'REGULAR'])
            ->test(BookingWizard::class)
            ->assertSet('serviceTier', 'REGULAR')
            ->assertSee('Total distance')
            ->assertSee('Base route estimate by distance');
        $regularDays = $component->get('transitDays');
        $regularEta = trans_choice('booking.tier_eta', $regularDays, ['days' => $regularDays]);
        $component->assertSee($regularEta)->set('serviceTier', 'EXPRESS');
        $expressDays = $component->get('transitDays');
        $expressEta = trans_choice('booking.tier_eta', $expressDays, ['days' => $expressDays]);
        $this->assertLessThanOrEqual($regularDays, $expressDays);
        $component->assertSee($expressEta)
            ->assertSee('AIR:')
            ->call('clearRouteAddress', 'dest')
            ->assertSet('serviceTier', '')
            ->assertSet('destinationPortId', null)
            ->assertSet('plannedLegs', [])
            ->assertDontSee($expressEta)
            ->call('setDestinationCoordinates', 3.139, 101.687, 'Kuala Lumpur', 'MY')
            ->assertSet('serviceTier', '')
            ->set('serviceTier', 'REGULAR')
            ->assertSee('SEA:')
            ->call('setDestinationCoordinates', 3.140, 101.687, 'New delivery pin', 'MY')
            ->assertSet('serviceTier', '')
            ->assertSet('plannedLegs', []);

        $component->set('serviceTier', 'REGULAR')->assertSee('Base route estimate by distance');
        $initialEstimate = $component->get('grandTotal');
        $component->call('nextStep')
            ->set('items.0.quantity', 1)
            ->set('items.0.weight_kg', 2)
            ->set('items.0.length_cm', 10)
            ->set('items.0.width_cm', 10)
            ->set('items.0.height_cm', 10)
            ->call('prevStep')
            ->assertDontSee('Base route estimate by distance');
        $this->assertGreaterThan($initialEstimate, $component->get('grandTotal'));
    }

    public function test_booking_wizard_supports_same_hub_and_cleanly_discards_unpaid_draft_on_cancel_edit(): void
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();

        $component = Livewire::actingAs($customer, 'customer')
            ->test(BookingWizard::class)
            ->call('setOriginCoordinates', -6.1200, 106.8500, 'North Jakarta Depot', 'ID')
            ->call('setDestinationCoordinates', -6.2200, 106.9200, 'East Jakarta Store', 'ID')
            ->set('serviceTier', 'REGULAR')
            ->call('nextStep')
            ->assertSet('currentStep', 2)
            ->set('hsCode', '8471.30')
            ->set('cargoType', 'GENERAL_CARGO')
            ->set('declaredValue', 12000000)
            ->set('items', [[
                'item_name' => 'Retail Parcels',
                'package_type' => 'CARTON',
                'quantity' => 2,
                'weight_kg' => 15,
                'length_cm' => 40,
                'width_cm' => 30,
                'height_cm' => 20,
                'volume_cbm' => 0.048,
                'is_dangerous_good' => false,
            ]])
            ->call('proceedToPayment')
            ->assertSet('currentStep', 3)
            ->assertHasNoErrors();

        $draftBookingId = $component->get('createdBookingId');
        $draftInvoiceId = $component->get('createdInvoiceId');
        $discardedQr = PaymentTransaction::where('invoice_id', $draftInvoiceId)->sole();

        // Cancelling uncommitted unpaid Step 3 draft removes orphan booking & invoice cleanly and returns to Step 2
        $component->call('cancelAndEditConsignment')
            ->assertSet('currentStep', 2)
            ->assertSet('createdBookingId', null)
            ->assertSet('createdInvoiceId', null);

        $this->assertDatabaseMissing('ops_cargo_bookings', ['id' => $draftBookingId]);
        $this->assertDatabaseMissing('adm_invoices', ['id' => $draftInvoiceId]);
        $late = app(PayGPaymentGatewayService::class)->processSettlement($discardedQr->transaction_ref);
        $this->assertFalse($late['success']);
        $this->assertStringContainsString('Manual reconciliation', $late['message']);

        AdmSystemSetting::set('payg_qris_static_payload', '');
        $component->call('proceedToPayment')
            ->assertSet('currentStep', 3)
            ->assertHasErrors('payment');
        $this->assertFalse(PaymentTransaction::where('invoice_id', $component->get('createdInvoiceId'))->exists());

        $this->configureTestMerchant();
        $component->call('regenerateQris')->assertHasNoErrors();
        $this->assertTrue(PaymentTransaction::where('invoice_id', $component->get('createdInvoiceId'))->exists());

        $booking = OpsCargoBooking::where('origin_address', 'North Jakarta Depot')->firstOrFail();
        $this->assertTrue($booking->departureSummary()['local_only']);
        $this->assertNull($booking->departureSummary()['expected_departure_at']);
        $this->assertNull($booking->departureSummary()['actual_departure_at']);
        $this->assertNull($booking->route_id);
        $this->assertSame('IDJKT', $booking->origin_hub_id);
        $this->assertSame('IDJKT', $booking->destination_hub_id);
        $this->assertSame(['FIRST_MILE', 'LAST_MILE'], $booking->shipmentLegs()->pluck('leg_type')->all());

        $invoice = AdmInvoice::where('cargo_booking_id', $booking->id)->firstOrFail();
        $invoice->update(['payment_status' => AdmInvoice::STATUS_PAID_SETTLED, 'paid_at' => now()]);

        $component->call('pollPaymentStatus')
            ->assertSet('isPaid', true)
            ->assertSet('showSuccessModal', true)
            ->assertSee('Consignment Created Successfully!')
            ->assertSee(route('customer.tracking.show', $booking->id), false)
            ->assertDontSee("customer.fastcargo.local/track/{$booking->tracking_number}", false);

        // Booking detail & tracking detail load cleanly for Same-Hub orders without route_id
        $this->actingAs($customer, 'customer')
            ->get("http://customer.fastcargo.local/bookings/{$booking->id}")
            ->assertStatus(200)
            ->assertSee(route('customer.tracking.show', $booking->id), false)
            ->assertDontSee("customer.fastcargo.local/track/{$booking->tracking_number}", false);

        $this->actingAs($customer, 'customer')
            ->get("http://customer.fastcargo.local/tracking/{$booking->id}")
            ->assertStatus(200)
            ->assertSee('Local delivery within one hub')
            ->assertSee(config('app.portal_urls.landing').'/track/'.$booking->tracking_number, false)
            ->assertDontSee("customer.fastcargo.local/track/{$booking->tracking_number}", false);

        $this->actingAs($customer, 'customer')
            ->get('http://customer.fastcargo.local/')
            ->assertStatus(200)
            ->assertSee($booking->tracking_number);
    }

    public function test_public_tracking_masks_residential_pins_while_authenticated_customer_sees_full_legs(): void
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $engine = app(RoutingEngineService::class);

        $jkt = Port::findOrFail('IDJKT');
        $sin = Port::findOrFail('SGSIN');
        $plan = $engine->planRoute($jkt, $sin, 'REGULAR', 'GENERAL_CARGO', 40, 0.3);

        $booking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-PRIV-901',
            'shipper_id' => $customer->id,
            'service_tier' => 'REGULAR',
            'origin_address' => 'Secret Home Jl. Melati No. 7',
            'origin_lat' => -6.2199,
            'origin_lng' => 106.8199,
            'origin_hub_id' => 'IDJKT',
            'destination_address' => 'Secret Condo Marina Bay',
            'destination_lat' => 1.2899,
            'destination_lng' => 103.8599,
            'destination_hub_id' => 'SGSIN',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 40,
            'total_volume_cbm' => 0.3,
            'declared_goods_value' => 5000000,
            'cargo_status' => 'IN_TRANSIT',
        ]);
        $engine->persistLegsForBooking($booking, $plan['legs']);

        // Unauthenticated public tracking masks residential coordinates and addresses
        $publicResp = $this->get("http://fastcargo.local/track/{$booking->tracking_number}");
        $publicResp->assertStatus(200)
            ->assertSee('Multi-Leg Hub Routing Chain')
            ->assertSee('FIRST_MILE')
            ->assertSee('INTERNATIONAL_LINEHAUL')
            ->assertDontSee('Secret Home Jl. Melati No. 7')
            ->assertDontSee('Secret Condo Marina Bay')
            ->assertDontSee('-6.2199')
            ->assertDontSee('106.8199')
            ->assertDontSee('1.2899')
            ->assertDontSee('103.8599');

        // Authenticated owner sees multi-leg chain & exact door-to-door coordinates
        $authResp = $this->actingAs($customer, 'customer')
            ->get("http://customer.fastcargo.local/tracking/{$booking->id}");

        $authResp->assertStatus(200)
            ->assertSee('Multi-Leg Chain')
            ->assertSee('Secret Home Jl. Melati No. 7')
            ->assertSee('-6.2199');

        // Signed-in owner hitting /track/{resi} on customer domain redirects to authenticated portal tracking.
        $this->actingAs($customer, 'customer')
            ->get("http://customer.fastcargo.local/track/{$booking->tracking_number}")
            ->assertRedirect(route('customer.tracking.show', $booking->id));

        // Explicit landing domain link continues serving public masked tracking even when signed in.
        $this->actingAs($customer, 'customer')
            ->get("http://fastcargo.local/track/{$booking->tracking_number}")
            ->assertStatus(200)
            ->assertDontSee('Secret Home Jl. Melati No. 7');
    }

    public function test_ai_widget_and_landing_reflect_multi_leg_services_without_corporate_or_fcl(): void
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();

        Livewire::actingAs($customer, 'customer')
            ->test(AiChatWidget::class, ['role' => 'customer'])
            ->assertDontSee('FCL')
            ->assertDontSee('CORPORATE');

        $this->get('http://fastcargo.local/')
            ->assertStatus(200)
            ->assertSee('Multi-Modal')
            ->assertDontSee('CORPORATE_FCL')
            ->assertDontSee('FCL');
    }

    /**
     * Test Booking Wizard HS code selection enforces category locking and validation (D02-03).
     */
    public function test_wizard_hs_code_selection_enforces_category_locking_and_validation(): void
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();

        $component = Livewire::actingAs($customer, 'customer')
            ->test(BookingWizard::class)
            ->call('setOriginCoordinates', -6.1050, 106.8847, 'Tanjung Priok Port', 'ID')
            ->call('setDestinationCoordinates', 1.2654, 103.8198, 'Port of Singapore', 'SG')
            ->set('serviceTier', 'REGULAR')
            ->call('nextStep')
            ->assertSet('currentStep', 2);

        // 1. Selecting Reefer HS Code auto-sets REEFER_PERISHABLE
        $component->set('hsCode', '0306.17')
            ->assertSet('cargoType', 'REEFER_PERISHABLE');

        // 2. Selecting Dangerous HS Code (2905.11 Methanol) auto-sets DANGEROUS_GOODS
        $component->set('hsCode', '2905.11')
            ->assertSet('cargoType', 'DANGEROUS_GOODS');

        // 3. User attempting to switch back to GENERAL_CARGO while hazardous HS code is active is locked back
        $component->set('cargoType', 'GENERAL_CARGO')
            ->assertSet('cargoType', 'DANGEROUS_GOODS')
            ->assertHasErrors(['cargoType']);

        // 4. Invalid non-existent HS code fails validation
        $component->set('hsCode', '9999.99')
            ->set('cargoType', 'GENERAL_CARGO')
            ->call('nextStep')
            ->assertHasErrors(['hsCode']);
    }
}
