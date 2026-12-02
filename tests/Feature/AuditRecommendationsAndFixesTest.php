<?php

namespace Tests\Feature;

use App\Jobs\DispatchLegTelemetryJob;
use App\Jobs\SendWhatsAppNotification;
use App\Modules\Customer\Livewire\BookingWizard;
use App\Modules\Operator\Services\LegExecutionService;
use App\Modules\Shared\Middleware\ResolvePortalSessionCookie;
use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\AdmLegPayout;
use App\Modules\Shared\Models\AdmRevenueSplit;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\EscrowSettlementService;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use App\Modules\Shared\Services\RoutingEngineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuditRecommendationsAndFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_sec01_portal_hosts_receive_isolated_session_cookies_without_wildcard_domain(): void
    {
        $this->assertSame('fastcargo_admin_session', ResolvePortalSessionCookie::cookieNameForHost('admin.fastcargo.local'));
        $this->assertSame('fastcargo_operator_session', ResolvePortalSessionCookie::cookieNameForHost('operator.leonproject.my.id'));
        $this->assertSame('fastcargo_customer_session', ResolvePortalSessionCookie::cookieNameForHost('customer.fastcargo.local'));
        $this->assertSame('fastcargo_session', ResolvePortalSessionCookie::cookieNameForHost('fastcargo.local'));

        $cases = [
            'http://customer.fastcargo.local/login' => 'fastcargo_customer_session',
            'http://operator.fastcargo.local/login' => 'fastcargo_operator_session',
            'http://admin.fastcargo.local/login' => 'fastcargo_admin_session',
            'http://fastcargo.local/' => 'fastcargo_session',
        ];

        foreach ($cases as $url => $expectedCookie) {
            $resp = $this->get($url);
            $resp->assertStatus(200);

            $matchingCookie = collect($resp->headers->getCookies())
                ->first(fn ($cookie): bool => $cookie->getName() === $expectedCookie);

            $this->assertNotNull($matchingCookie, "Expected isolated session cookie {$expectedCookie} on {$url}");
            $this->assertNull($matchingCookie->getDomain(), "Session cookie {$expectedCookie} must not set shared wildcard domain");
        }
    }

    public function test_sec01_admin_failed_non_admin_login_does_not_invalidate_entire_session(): void
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();

        $response = $this->withSession(['customer_context' => 'saved'])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('http://admin.fastcargo.local/login', [
                'login' => $customer->email,
                'password' => 'password',
            ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors('login')->assertSessionHas('customer_context', 'saved');
        $this->assertGuest('admin');
    }

    public function test_public_tracking_uuid_comparison_does_not_redirect_other_logged_in_customer(): void
    {
        $owner = User::where('email', 'customer@example.com')->firstOrFail();
        $otherCustomer = User::create([
            'name' => 'Another Customer',
            'email' => 'other-customer@example.com',
            'password' => Hash::make('password'),
            'user_type' => 'RETAIL_CUSTOMER',
            'status' => 'ACTIVE',
            'email_verified_at' => now(),
        ]);

        $booking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-UUID-CHECK-01',
            'shipper_id' => $owner->id,
            'service_tier' => 'REGULAR',
            'origin_hub_id' => 'IDJKT',
            'destination_hub_id' => 'SGSIN',
            'origin_address' => 'Private Warehouse North Jakarta',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 50,
            'total_volume_cbm' => 0.4,
            'declared_goods_value' => 5000000,
            'cargo_status' => OpsCargoBooking::STATUS_BOOKED,
        ]);

        // Different customer hitting /track/{resi} on customer domain MUST NOT redirect to owner's tracking view.
        $this->actingAs($otherCustomer, 'customer')
            ->withSession(['customer_context' => 'saved'])
            ->get("http://customer.fastcargo.local/track/{$booking->tracking_number}")
            ->assertStatus(200)
            ->assertDontSee('Private Warehouse North Jakarta');

        // Actual owner hitting /track/{resi} on customer domain DOES redirect.
        $this->actingAs($owner, 'customer')
            ->withSession(['customer_context' => 'saved'])
            ->get("http://customer.fastcargo.local/track/{$booking->tracking_number}")
            ->assertRedirect(route('customer.tracking.show', $booking->id));
    }

    public function test_telemetry_job_and_leg_execution_halt_on_failed_hold_or_frozen_bookings(): void
    {
        Queue::fake();

        $engine = app(RoutingEngineService::class);
        $legService = app(LegExecutionService::class);
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $idOn = OpsOperatorProfile::where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)->where('country_code', 'ID')->firstOrFail();

        $jkt = Port::findOrFail('IDJKT');
        $bkk = Port::findOrFail('THBKK');
        $plan = $engine->planRoute($jkt, $bkk, 'REGULAR', 'GENERAL_CARGO', 100, 0.8);

        $booking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-HALT-GUARD-01',
            'shipper_id' => $customer->id,
            'service_tier' => 'REGULAR',
            'origin_hub_id' => 'IDJKT',
            'destination_hub_id' => 'THBKK',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 100,
            'total_volume_cbm' => 0.8,
            'declared_goods_value' => 10000000,
            'cargo_status' => OpsCargoBooking::STATUS_FAILED,
        ]);
        $legs = $engine->persistLegsForBooking($booking, $plan['legs']);

        $invoice = AdmInvoice::create([
            'invoice_number' => 'INV-HALT-01',
            'user_id' => $customer->id,
            'cargo_booking_id' => $booking->id,
            'total_invoice_amount' => $plan['total_fee_idr'],
            'currency' => 'IDR',
            'due_date' => now()->addDays(5)->toDateString(),
            'payment_status' => AdmInvoice::STATUS_PAID_SETTLED,
            'paid_at' => now(),
        ]);
        $escrow = app(EscrowSettlementService::class)->fundEscrowFromPaidInvoice($invoice);

        $leg1 = $legs->get(0);
        $leg2 = $legs->get(1);
        $leg3 = $legs->get(2);
        $leg2->update(['status' => OpsShipmentLeg::STATUS_FAILED]);

        // Job & autoStartBooking must refuse to run or advance past FAILED booking/leg.
        $this->assertNull($legService->autoStartBooking($booking->fresh()));
        (new DispatchLegTelemetryJob($leg1->id, 5, 5))->handle();
        $this->assertSame(OpsCargoBooking::STATUS_FAILED, $booking->fresh()->cargo_status);
        $this->assertSame(AdmEscrowLedger::STATUS_HELD_IN_ESCROW, $escrow->fresh()->escrow_status);
        $this->assertSame(OpsShipmentLeg::STATUS_ASSIGNED, $leg3->fresh()->status);

        // Even if booking temporarily wasn't marked FAILED, a FAILED intermediate leg stops chain completion.
        $booking->update(['cargo_status' => OpsCargoBooking::STATUS_IN_TRANSIT]);
        $leg1->update(['status' => OpsShipmentLeg::STATUS_IN_TRANSIT]);
        (new DispatchLegTelemetryJob($leg1->id, 5, 5))->handle();
        $this->assertSame(OpsShipmentLeg::STATUS_IN_TRANSIT, $leg1->fresh()->status);
        $this->assertSame(OpsShipmentLeg::STATUS_ASSIGNED, $leg3->fresh()->status);

        // Weather hold & Dispute Frozen also halt telemetry and manual dispatch.
        $leg2->update(['status' => OpsShipmentLeg::STATUS_ASSIGNED]);
        $booking->update(['cargo_status' => OpsCargoBooking::STATUS_WEATHER_HOLD]);
        (new DispatchLegTelemetryJob($leg1->id, 5, 5))->handle();
        $this->assertSame(OpsShipmentLeg::STATUS_IN_TRANSIT, $leg1->fresh()->status);

        try {
            $legService->dispatchLeg($leg2->fresh(), $idOn);
            $this->fail('Expected dispatchLeg to block WEATHER_HOLD booking');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('leg', $e->errors());
        }

        $booking->update(['cargo_status' => OpsCargoBooking::STATUS_BOOKED]);
        $escrow->update(['escrow_status' => AdmEscrowLedger::STATUS_DISPUTE_FROZEN]);
        (new DispatchLegTelemetryJob($leg1->id, 5, 5))->handle();
        $this->assertSame(OpsShipmentLeg::STATUS_IN_TRANSIT, $leg1->fresh()->status);
    }

    public function test_bus01_full_refund_workflow_updates_ledger_blocks_downstream_ops_and_renders_views(): void
    {
        Queue::fake();

        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $jktOperator = User::where('email', 'operator.id@fastcargo.com')->firstOrFail();
        $jktProfile = $jktOperator->operatorProfile;

        $customer->update(['phone' => '+6281234500099']);

        $engine = app(RoutingEngineService::class);
        $jkt = Port::findOrFail('IDJKT');
        $sin = Port::findOrFail('SGSIN');
        $plan = $engine->planRoute($jkt, $sin, 'REGULAR', 'GENERAL_CARGO', 50, 0.5);

        $booking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-REFUND-FULL-01',
            'shipper_id' => $customer->id,
            'service_tier' => 'REGULAR',
            'origin_hub_id' => 'IDJKT',
            'destination_hub_id' => 'SGSIN',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 50,
            'total_volume_cbm' => 0.5,
            'declared_goods_value' => 10000000,
            'cargo_status' => OpsCargoBooking::STATUS_FAILED,
            'assigned_operator_id' => $jktProfile->id,
        ]);
        $legs = $engine->persistLegsForBooking($booking, $plan['legs']);
        $legs->first()->update(['status' => OpsShipmentLeg::STATUS_FAILED]);

        $invoice = AdmInvoice::create([
            'invoice_number' => 'INV-REFUND-FULL-01',
            'user_id' => $customer->id,
            'cargo_booking_id' => $booking->id,
            'total_invoice_amount' => 5000000.00,
            'currency' => 'IDR',
            'due_date' => now()->addDays(7)->toDateString(),
            'payment_status' => AdmInvoice::STATUS_PAID_SETTLED,
            'paid_at' => now(),
        ]);
        $escrow = app(EscrowSettlementService::class)->fundEscrowFromPaidInvoice($invoice);

        $incident = OpsIncidentEscalation::create([
            'id' => Str::uuid()->toString(),
            'incident_ticket_no' => 'INC-REFUND-001',
            'cargo_booking_id' => $booking->id,
            'reporter_operator_id' => $jktProfile->id,
            'incident_type' => 'CUSTOMS_SEIZURE',
            'requested_amount' => 1200000.00,
            'approval_status' => OpsIncidentEscalation::STATUS_PENDING_REVIEW,
            'admin_notes' => 'Official customs seizure exception.',
        ]);

        $checkpoint = $booking->trackingEvents()->create([
            'event_name' => 'Hub handover before refund review', 'event_type' => 'leg_handed_over',
            'current_status' => OpsCargoBooking::STATUS_FAILED, 'source' => 'operator',
            'event_timestamp' => now()->subHour(), ...OpsTrackingEvent::hubLocation($jkt),
        ]);

        // Admin approves full refund
        $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://admin.fastcargo.local/incidents/{$incident->id}/refund", [
                'admin_notes' => 'Full refund authorized after seizure verification.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $invoice->refresh();
        $escrow->refresh();
        $incident->refresh();

        $this->assertSame(AdmInvoice::STATUS_REFUNDED, $invoice->payment_status);
        $this->assertNull($invoice->refunded_at);
        $this->assertNotNull($invoice->refund_transaction_ref);
        $this->assertNull($invoice->refunded_amount);
        $this->assertSame(AdmEscrowLedger::STATUS_REFUNDED, $escrow->escrow_status);
        $this->assertSame('pending', $escrow->refundDisbursementState());
        $this->assertSame($invoice->refund_transaction_ref, $escrow->refund_transaction_ref);
        $this->assertSame(5000000.00, (float) $escrow->approved_refund_amount);
        $this->assertNull($escrow->refunded_amount);
        $this->assertSame(0.0, $escrow->heldAmount());
        $this->assertSame(OpsIncidentEscalation::STATUS_APPROVED_REFUND, $incident->approval_status);
        $this->assertDatabaseMissing('payment_transactions', ['transaction_ref' => $invoice->refund_transaction_ref]);

        Queue::assertPushed(SendWhatsAppNotification::class, fn ($job): bool => $job->contextTag === 'customer_escrow_refund'
            && str_contains($job->message, 'Awaiting Disbursement'));

        // Downstream guards: cannot double-refund, cannot markPaid, cannot generate QRIS, cannot log ePOD or tracking milestone
        $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://admin.fastcargo.local/invoices/{$invoice->id}/mark-paid")
            ->assertSessionHas('warning');
        $this->assertSame(AdmInvoice::STATUS_REFUNDED, $invoice->fresh()->payment_status);

        $this->assertNull(app(PayGPaymentGatewayService::class)->resolveOrGenerateCheckout($invoice, $customer));

        $sgOperator = User::where('email', 'operator.sg@fastcargo.com')->firstOrFail();

        $this->actingAs($jktOperator, 'operator')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://operator.fastcargo.local/epod/{$booking->id}", [
                'recipient_name' => 'Test',
                'recipient_phone' => '628111111111',
                'latitude' => -6.1,
                'longitude' => 106.8,
            ])
            ->assertForbidden();

        $this->actingAs($sgOperator, 'operator')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://operator.fastcargo.local/epod/{$booking->id}", [
                'recipient_name' => 'Test',
                'recipient_phone' => '65811111111',
                'latitude' => 1.3092,
                'longitude' => 103.8341,
            ])
            ->assertSessionHas('error');
        $this->assertSame(OpsCargoBooking::STATUS_FAILED, $booking->fresh()->cargo_status);

        $this->actingAs($jktOperator, 'operator')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://operator.fastcargo.local/tracking/{$booking->id}/event", [
                'event_name' => 'Attempted post-refund milestone',
                'current_status' => 'SAILING',
                'latitude' => -6.1,
                'longitude' => 106.8,
            ])
            ->assertSessionHas('error');

        // Hub operator booking inspection remains accessible (no 404), hides ePOD & mutation actions, and blocks manifest consolidation
        $this->actingAs($jktOperator, 'operator')
            ->get("http://operator.fastcargo.local/bookings/{$booking->id}")
            ->assertStatus(200)
            ->assertSee('REFUNDED')
            ->assertSee('Escrow &amp; Invoice Status', false)
            ->assertDontSee('Awaiting Settlement')
            ->assertDontSee('ePOD Terminal');

        $manifest = OpsManifest::create([
            'id' => Str::uuid()->toString(),
            'manifest_number' => 'MMK-GUARD-001',
            'origin_port_id' => 'IDJKT',
            'destination_port_id' => 'SGSIN',
            'vessel_or_vehicle_name' => 'MV Guard',
            'voyage_number' => 'V-01',
            'departure_eta' => now()->addDay(),
            'arrival_eta' => now()->addDays(3),
            'status' => OpsManifest::STATUS_PREPARING,
        ]);

        $this->actingAs($jktOperator, 'operator')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://operator.fastcargo.local/manifests/{$manifest->id}/assign-leg", [
                'shipment_leg_id' => $legs->first()->id,
                'container_serial_number' => 'FCGU1234567',
                'container_type' => 'DRY_20FT',
            ])
            ->assertSessionHas('error');

        // Re-running fundEscrowFromPaidInvoice must never revert REFUNDED escrow back to HELD_IN_ESCROW
        $escrowAfterReFund = app(EscrowSettlementService::class)->fundEscrowFromPaidInvoice($invoice);
        $this->assertSame(AdmEscrowLedger::STATUS_REFUNDED, $escrowAfterReFund?->escrow_status);

        // Customer & Admin invoice views & PDF show REFUNDED (not UNPAID or QRIS)
        $this->actingAs($customer, 'customer')
            ->withSession(['customer_context' => 'saved'])
            ->get("http://customer.fastcargo.local/invoices/{$invoice->id}")
            ->assertStatus(200)
            ->assertSee('Awaiting disbursement')
            ->assertSee($invoice->refund_transaction_ref)
            ->assertDontSee('Regenerate QR Code');

        $pdfHtml = view('customer.invoices.pdf', ['invoice' => $invoice->load(['user.addresses', 'booking'])])->render();
        $this->assertStringContainsString('Awaiting disbursement', $pdfHtml);
        $this->assertStringNotContainsString('UNPAID / OUTSTANDING', $pdfHtml);

        $this->actingAs($admin, 'admin')
            ->get("http://admin.fastcargo.local/invoices/{$invoice->id}")
            ->assertStatus(200)
            ->assertSee($invoice->refund_transaction_ref)
            ->assertDontSee('Authorize Manual Settlement');
        $finance = $this->financeUser();
        $transferUrl = "http://admin.fastcargo.local/finance/refunds/{$escrow->id}/disburse";
        $transfer = [
            'refund_transfer_reference' => 'BANK-TEST-01',
            'refund_transfer_amount' => '5000000.00',
            'refund_transferred_at' => now()->toIso8601String(),
        ];
        $this->actingAs($admin, 'admin')->postJson($transferUrl, $transfer)->assertForbidden();
        $this->actingAs($admin, 'admin')->get('http://admin.fastcargo.local/finance?tab=refunds')
            ->assertOk()->assertSee('Awaiting disbursement')->assertDontSee('name="refund_transfer_reference"', false);
        $this->flushSession()->actingAs($finance, 'admin')->get('http://admin.fastcargo.local/finance?tab=refunds')
            ->assertOk()->assertSee($booking->tracking_number)->assertSee('name="refund_transfer_reference"', false);
        $this->postJson($transferUrl, array_replace($transfer, ['refund_transfer_amount' => '4999999.99']))
            ->assertUnprocessable()->assertJsonValidationErrors('refund_transfer_amount');
        $this->postJson($transferUrl, array_replace($transfer, ['refund_transferred_at' => now()->addHour()->toIso8601String()]))
            ->assertUnprocessable()->assertJsonValidationErrors('refund_transferred_at');
        $this->postJson($transferUrl, array_replace($transfer, ['refund_transferred_at' => now()->subHour()->toIso8601String()]))
            ->assertUnprocessable()->assertJsonValidationErrors('refund_transferred_at');

        $this->post($transferUrl, $transfer)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($transferUrl, $transfer)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($transferUrl, array_replace($transfer, ['refund_transfer_reference' => 'BANK-DIFFERENT']))
            ->assertUnprocessable()->assertJsonValidationErrors('refund_transfer_reference');
        $escrow->refresh();
        $invoice->refresh();
        $this->assertSame('recorded', $escrow->refundDisbursementState());
        $this->assertSame('BANK-TEST-01', $escrow->refund_transfer_reference);
        $this->assertSame($finance->id, $escrow->refund_transfer_recorded_by);
        $this->assertSame('5000000.00', $invoice->refunded_amount);
        $this->assertSame($transfer['refund_transferred_at'], $invoice->refunded_at->toIso8601String());
        $this->assertSame(1, PaymentTransaction::where('transaction_ref', $invoice->refund_transaction_ref)
            ->where('payment_status', PaymentTransaction::STATUS_REFUNDED)->count());
        $this->assertSame(1, DB::table('adm_immutable_audit_trails')->where('action', 'REFUND_TRANSFER_RECORDED')
            ->where('target_id', $escrow->id)->count());
        $this->assertSame($checkpoint->id, $booking->positionEvents()->sole()->id);
        $this->assertSame(1, $booking->trackingEvents()->where('event_type', 'refund_transfer_recorded')->count());
        Queue::assertPushed(SendWhatsAppNotification::class, fn ($job): bool => $job->contextTag === 'customer_escrow_refund'
            && str_contains($job->message, 'Transfer Recorded by Finance'));

        $this->actingAs($customer, 'customer')->get("http://customer.fastcargo.local/invoices/{$invoice->id}")
            ->assertOk()->assertSee('Transfer recorded by Finance')->assertSee('BANK-TEST-01');
        $token = $customer->createToken('refund-provenance')->plainTextToken;
        Auth::forgetGuards();
        $this->getJson("/api/shipments/{$booking->id}/tracking", ['Authorization' => 'Bearer '.$token])
            ->assertOk()->assertJsonFragment(['event_type' => 'refund_transfer_recorded', 'source' => 'administrative'])
            ->assertJsonMissing(['actor_user_id' => $finance->id]);
    }

    public function test_bus01_demurrage_and_partial_refund_allocates_payout_and_refunds_remainder(): void
    {
        Queue::fake();

        $admin = User::where('email', 'admin@fastcargo.internal')->firstOrFail();
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $jktOperator = User::where('email', 'operator.id@fastcargo.com')->firstOrFail();
        $jktProfile = $jktOperator->operatorProfile;

        $customer->update(['phone' => '+6281234500088']);

        $engine = app(RoutingEngineService::class);
        $jkt = Port::findOrFail('IDJKT');
        $sin = Port::findOrFail('SGSIN');
        $plan = $engine->planRoute($jkt, $sin, 'REGULAR', 'GENERAL_CARGO', 50, 0.5);

        $booking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-DEMURRAGE-01',
            'shipper_id' => $customer->id,
            'service_tier' => 'REGULAR',
            'origin_hub_id' => 'IDJKT',
            'destination_hub_id' => 'SGSIN',
            'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 50,
            'total_volume_cbm' => 0.5,
            'declared_goods_value' => 10000000,
            'cargo_status' => OpsCargoBooking::STATUS_FAILED,
            'assigned_operator_id' => $jktProfile->id,
        ]);
        $legs = $engine->persistLegsForBooking($booking, $plan['legs']);
        $failedLeg = $legs->first();
        $failedLeg->update(['status' => OpsShipmentLeg::STATUS_FAILED]);

        $invoice = AdmInvoice::create([
            'invoice_number' => 'INV-DEMURRAGE-01',
            'user_id' => $customer->id,
            'cargo_booking_id' => $booking->id,
            'total_invoice_amount' => 4000000.00,
            'currency' => 'IDR',
            'due_date' => now()->addDays(7)->toDateString(),
            'payment_status' => AdmInvoice::STATUS_PAID_SETTLED,
            'paid_at' => now(),
        ]);
        $escrow = app(EscrowSettlementService::class)->fundEscrowFromPaidInvoice($invoice);

        $incident = OpsIncidentEscalation::create([
            'id' => Str::uuid()->toString(),
            'incident_ticket_no' => 'INC-DEMUR-001',
            'cargo_booking_id' => $booking->id,
            'reporter_operator_id' => $jktProfile->id,
            'incident_type' => 'CAPACITY_OVERLOAD',
            'requested_amount' => 1000000.00,
            'approval_status' => OpsIncidentEscalation::STATUS_PENDING_REVIEW,
            'admin_notes' => 'Hub handling & demurrage charge.',
        ]);

        // Invalid demurrage >= total escrow must fail validation
        $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://admin.fastcargo.local/incidents/{$incident->id}/demurrage", [
                'demurrage_amount' => 4000000,
            ])
            ->assertSessionHasErrors('demurrage_amount');

        // Valid demurrage of 1,000,000 leaves 3,000,000 customer refund
        $this->actingAs($admin, 'admin')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://admin.fastcargo.local/incidents/{$incident->id}/demurrage", [
                'demurrage_amount' => 1000000,
                'admin_notes' => 'Approved IDR 1M hub demurrage.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $invoice->refresh();
        $escrow->refresh();
        $incident->refresh();

        $this->assertSame(AdmInvoice::STATUS_PARTIALLY_REFUNDED, $invoice->payment_status);
        $this->assertNull($invoice->refunded_amount);
        $this->assertSame(AdmEscrowLedger::STATUS_PARTIAL_REFUNDED, $escrow->escrow_status);
        $this->assertSame(1000000.00, (float) $escrow->demurrage_amount);
        $this->assertSame(3000000.00, (float) $escrow->approved_refund_amount);
        $this->assertSame('pending', $escrow->refundDisbursementState());
        $this->assertSame(OpsIncidentEscalation::STATUS_APPROVED_PARTIAL_DEMURRAGE, $incident->approval_status);

        $split = AdmRevenueSplit::where('cargo_booking_id', $booking->id)->firstOrFail();
        $this->assertSame(1000000.00, (float) $split->operator_share_amount);

        $payout = AdmLegPayout::where('cargo_booking_id', $booking->id)->firstOrFail();
        $this->assertSame(1000000.00, (float) $payout->payout_amount_idr);
        $this->assertSame($failedLeg->id, $payout->shipment_leg_id);

        $idOn = OpsOperatorProfile::with('user')
            ->where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)
            ->where('country_code', 'ID')
            ->firstOrFail();

        // Unified Country Operator booking index, show, and live endpoint reflect PARTIALLY_REFUNDED consistently without 404s
        $this->flushSession()->actingAs($idOn->user, 'operator')
            ->get('http://operator.fastcargo.local/bookings')
            ->assertStatus(200)
            ->assertSee($booking->tracking_number)
            ->assertSee('PARTIALLY_REFUNDED');

        $this->actingAs($idOn->user, 'operator')
            ->get("http://operator.fastcargo.local/bookings/{$booking->id}")
            ->assertStatus(200)
            ->assertSee('PARTIALLY_REFUNDED');

        $this->actingAs($idOn->user, 'operator')
            ->get("http://operator.fastcargo.local/bookings/{$booking->id}/live")
            ->assertStatus(200)
            ->assertJsonPath('cargo_status', OpsCargoBooking::STATUS_FAILED);

        $pdfHtml = view('customer.invoices.pdf', [
            'invoice' => $invoice->fresh()->load(['user.addresses', 'booking.escrowLedger']),
        ])->render();
        $this->assertStringContainsString('Awaiting disbursement', $pdfHtml);
        $this->assertStringContainsString('Hub Demurrage Settlement', $pdfHtml);

        $this->flushSession()->actingAs($this->financeUser(), 'admin')
            ->post("http://admin.fastcargo.local/finance/refunds/{$escrow->id}/disburse", [
                'refund_transfer_reference' => 'BANK-TEST-PARTIAL',
                'refund_transfer_amount' => '3000000.00',
                'refund_transferred_at' => now()->toIso8601String(),
            ])->assertSessionHasNoErrors();
        $this->assertSame('3000000.00', $invoice->fresh()->refunded_amount);
        $this->assertSame('1000000.00', $escrow->fresh()->demurrage_amount);
        $this->assertSame(1, AdmLegPayout::where('cargo_booking_id', $booking->id)->count());

        // Hub operator fleet renders the map and keeps live updates connected
        $this->flushSession()->actingAs($jktOperator, 'operator')
            ->get('http://operator.fastcargo.local/fleet')
            ->assertStatus(200)
            ->assertDontSee('fleetStreamStatusBadge')->assertSee('id="fleetMap"', false)
            ->assertSee('connectFleetSocket');
    }

    public function test_wallet_refund_is_credited_once_and_legacy_refund_stays_out_of_transfer_queue(): void
    {
        Queue::fake();
        $customer = User::whereEmail('customer@example.com')->sole();
        $admin = User::whereEmail('admin@fastcargo.internal')->sole();
        $balanceBefore = (float) $customer->credit_balance_idr;
        $booking = OpsCargoBooking::create([
            'tracking_number' => 'FC-WALLET-TEST', 'shipper_id' => $customer->id,
            'origin_hub_id' => 'IDJKT', 'destination_hub_id' => 'SGSIN', 'cargo_status' => 'FAILED',
            'cargo_type' => 'GENERAL_CARGO', 'total_weight_kg' => 10, 'total_volume_cbm' => 1, 'declared_goods_value' => 1000,
        ]);
        $invoice = $booking->invoice()->create([
            'invoice_number' => 'FC-WALLET-INVOICE', 'user_id' => $customer->id, 'payment_status' => 'PAID_SETTLED',
            'total_invoice_amount' => 125000, 'due_date' => now()->addDay(),
        ]);
        $ledger = app(EscrowSettlementService::class)->fundEscrowFromPaidInvoice($invoice);
        $ticket = OpsIncidentEscalation::create([
            'incident_ticket_no' => 'FC-WALLET-TEST', 'cargo_booking_id' => $booking->id,
            'incident_type' => 'DAMAGE_CLAIM', 'approval_status' => 'PENDING_REVIEW',
        ]);
        $refundUrl = "http://admin.fastcargo.local/incidents/{$ticket->id}/refund";
        $this->actingAs($admin, 'admin')->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post($refundUrl, ['refund_to_wallet' => 1])->assertSessionHasNoErrors();
        $this->postJson($refundUrl, ['refund_to_wallet' => 1])->assertUnprocessable();
        $ledger->refresh();
        $this->assertSame('wallet', $ledger->refundDisbursementState());
        $this->assertSame($balanceBefore + 125000, (float) $customer->fresh()->credit_balance_idr);
        $this->assertSame(1, PaymentTransaction::where('transaction_ref', $ledger->refund_transaction_ref)
            ->where('payment_channel', 'CREDIT_WALLET')->count());
        $this->assertFalse(AdmEscrowLedger::awaitingRefundTransfer()->whereKey($ledger->id)->exists());

        // Preserve a pre-T10 refund snapshot with no record of an external transfer.
        $ledger->update(['refund_method' => null, 'approved_refund_amount' => null, 'refund_approved_at' => null]);
        $this->assertSame('legacy', $ledger->fresh()->refundDisbursementState());
        $this->assertFalse(AdmEscrowLedger::awaitingRefundTransfer()->whereKey($ledger->id)->exists());
        $this->assertFalse(AdmEscrowLedger::verifiedRefunds()->whereKey($ledger->id)->exists());
        $this->flushSession()->actingAs($this->financeUser(), 'admin')
            ->postJson("http://admin.fastcargo.local/finance/refunds/{$ledger->id}/disburse", [
                'refund_transfer_reference' => 'BANK-TEST-LEGACY', 'refund_transfer_amount' => '125000.00',
                'refund_transferred_at' => now()->toIso8601String(),
            ])->assertUnprocessable()->assertJsonValidationErrors('refund_transfer_reference');
        $this->get('http://admin.fastcargo.local/finance?tab=escrow&refund_history=1')
            ->assertOk()->assertSee('Historical refund, transfer evidence unavailable')->assertSee($ledger->refund_transaction_ref);
    }

    private function financeUser(): User
    {
        $user = User::create([
            'name' => 'Finance Operations', 'email' => 'finance-'.Str::random(10).'@example.test',
            'password' => Hash::make('password'), 'user_type' => 'ADMIN_USER', 'status' => 'ACTIVE',
        ]);
        $user->assignRole(Role::findByName('finance_admin', 'admin'));

        return $user;
    }

    public function test_ux02_eng01_booking_wizard_dg_safety_notice_and_prev_step_locks_express(): void
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();

        $component = Livewire::actingAs($customer, 'customer')
            ->test(BookingWizard::class)
            ->call('setOriginCoordinates', -6.1200, 106.8500, 'Jakarta Depot', 'ID')
            ->call('setDestinationCoordinates', 1.3521, 103.8198, 'Singapore Hub', 'SG')
            ->set('serviceTier', 'EXPRESS')
            ->call('nextStep')
            ->assertSet('currentStep', 2)
            ->assertSee('wire:key="wizard-item-', false)
            ->set('cargoType', 'DANGEROUS_GOODS')
            ->assertSee('Dangerous Goods Safety Policy')
            ->call('switchToRegularTier')
            ->assertSet('serviceTier', 'REGULAR')
            ->assertSee('Dangerous Goods Safety Policy');

        // Returning to Step 1 with DANGEROUS_GOODS keeps #tierExpress disabled
        $component->set('serviceTier', 'EXPRESS')
            ->call('prevStep')
            ->assertSet('currentStep', 1)
            ->assertSet('serviceTier', '')
            ->assertSee('Locked: Dangerous Goods require REGULAR sea/land linehaul.')
            ->assertSeeHtml('id="tierExpress"')
            ->assertSeeHtml('disabled');
    }
}
