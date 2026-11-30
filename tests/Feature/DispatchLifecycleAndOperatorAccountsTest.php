<?php

namespace Tests\Feature;

use App\Events\FleetLocationUpdated;
use App\Jobs\DispatchLegTelemetryJob;
use App\Mail\PasswordResetNotificationMail;
use App\Modules\Operator\Services\LegExecutionService;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsFleetTelemetry;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\Services\PasswordResetService;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use App\Notifications\ShipmentStatusNotification;
use Database\Seeders\AseanCountryOperatorSeeder;
use Database\Seeders\PortSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DispatchLifecycleAndOperatorAccountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_asean_seeder_uses_operator_country_emails_and_recovery_email_for_password_reset(): void
    {
        config(['app.operator_seeder.base_email' => 'taufiqmemucoba@gmail.com']);
        $this->seed(PortSeeder::class);
        $this->seed(AseanCountryOperatorSeeder::class);

        $idOn = User::where('username', 'on_id')->firstOrFail();
        $sgOn = User::where('username', 'on_sg')->firstOrFail();
        $this->assertNull(User::where('username', 'pjh_id')->first());

        $this->assertSame('operator.id@fastcargo.com', $idOn->email);
        $this->assertSame('operator.sg@fastcargo.com', $sgOn->email);
        $this->assertSame('taufiqmemucoba@gmail.com', $idOn->recovery_email);
        $this->assertSame('taufiqmemucoba@gmail.com', $sgOn->recovery_email);

        Mail::fake();
        $result = PasswordResetService::sendResetLink($idOn, 'operator', '127.0.0.1', 'PHPUnit', 'EMAIL');
        $this->assertTrue($result['success']);

        Mail::assertSent(PasswordResetNotificationMail::class, function (PasswordResetNotificationMail $mail): bool {
            return $mail->hasTo('taufiqmemucoba@gmail.com');
        });
    }

    public function test_manual_dispatch_one_click_hub_handover_operator_notifications_and_mandatory_epod(): void
    {
        Queue::fake();
        Notification::fake();

        $this->seed(PortSeeder::class);
        $this->seed(UserSeeder::class);
        $this->seed(AseanCountryOperatorSeeder::class);

        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $idOn = User::where('email', 'operator.id@fastcargo.com')->firstOrFail()->operatorProfile;
        $sgOn = User::where('email', 'operator.sg@fastcargo.com')->firstOrFail()->operatorProfile;

        $booking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-LIFECYCLE-01',
            'shipper_id' => $customer->id,
            'service_tier' => 'REGULAR',
            'booking_type' => 'RETAIL_LCL',
            'cargo_type' => 'GENERAL_CARGO',
            'origin_hub_id' => 'IDJKT',
            'destination_hub_id' => 'SGSIN',
            'origin_lat' => -6.2088,
            'origin_lng' => 106.8456,
            'destination_lat' => 1.3048,
            'destination_lng' => 103.8318,
            'total_weight_kg' => 25,
            'total_volume_cbm' => 0.1,
            'declared_goods_value' => 10000000,
            'cargo_status' => OpsCargoBooking::STATUS_BOOKED,
        ]);

        $leg1 = OpsShipmentLeg::create([
            'id' => (string) Str::uuid(),
            'cargo_booking_id' => $booking->id,
            'sequence_order' => 1,
            'leg_type' => OpsShipmentLeg::TYPE_FIRST_MILE,
            'from_hub_id' => 'IDJKT',
            'to_hub_id' => 'IDJKT',
            'transport_mode' => OpsShipmentLeg::MODE_TRUCK,
            'leg_fee_idr' => 150000,
            'status' => OpsShipmentLeg::STATUS_ASSIGNED,
        ]);

        $leg2 = OpsShipmentLeg::create([
            'id' => (string) Str::uuid(),
            'cargo_booking_id' => $booking->id,
            'sequence_order' => 2,
            'leg_type' => OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL,
            'from_hub_id' => 'IDJKT',
            'to_hub_id' => 'SGSIN',
            'transport_mode' => OpsShipmentLeg::MODE_SEA,
            'leg_fee_idr' => 350000,
            'status' => OpsShipmentLeg::STATUS_ASSIGNED,
        ]);

        $leg3 = OpsShipmentLeg::create([
            'id' => (string) Str::uuid(),
            'cargo_booking_id' => $booking->id,
            'sequence_order' => 3,
            'leg_type' => OpsShipmentLeg::TYPE_LAST_MILE,
            'from_hub_id' => 'SGSIN',
            'to_hub_id' => 'SGSIN',
            'transport_mode' => OpsShipmentLeg::MODE_TRUCK,
            'leg_fee_idr' => 120000,
            'status' => OpsShipmentLeg::STATUS_ASSIGNED,
        ]);

        $invoice = AdmInvoice::create([
            'invoice_number' => 'INV-LIFECYCLE-01',
            'cargo_booking_id' => $booking->id,
            'base_freight_amount' => 620000,
            'insurance_amount' => 50000,
            'handling_fee_amount' => 100000,
            'tax_amount' => 0,
            'total_invoice_amount' => 770000,
            'payment_status' => AdmInvoice::STATUS_UNPAID,
            'due_date' => now()->addDays(3),
        ]);

        $tx = PaymentTransaction::create([
            'invoice_id' => $invoice->id,
            'payer_user_id' => $customer->id,
            'transaction_ref' => 'SGPAY-LIFECYCLE-01',
            'payment_channel' => 'QRIS',
            'amount' => 770000,
            'status' => 'PENDING',
        ]);

        // 1. Settlement does NOT auto-dispatch Leg #1, and notifies ID Operator in-app!
        app(PayGPaymentGatewayService::class)->processSettlement($tx->transaction_ref);
        $this->assertSame(OpsShipmentLeg::STATUS_ASSIGNED, $leg1->fresh()->status);
        Queue::assertNotPushed(DispatchLegTelemetryJob::class);
        Notification::assertSentTo($idOn->user, ShipmentStatusNotification::class);

        // Pre-dispatch tracking map stays anchored at customer pickup coords with TRUCK mode (never hub coords or SEA fallback)
        $trackingHtml = $this->actingAs($customer, 'customer')
            ->get("http://customer.fastcargo.local/tracking/{$booking->id}")
            ->assertStatus(200)
            ->getContent();
        $decodedTrackingHtml = str_replace('\u0022', '"', $trackingHtml);
        $this->assertStringContainsString('"currentPos":[-6.2088,106.8456]', $decodedTrackingHtml);
        $this->assertStringContainsString('"defaultMovingMode":"TRUCK"', $decodedTrackingHtml);

        // 2. Operator manually dispatches Leg #1 -> pushed on dedicated 'telemetry' queue and starts from Origin Pickup coords
        $legService = app(LegExecutionService::class);
        $this->confirmTestPickup($booking, $idOn->user);
        $legService->dispatchLeg($leg1->fresh(), $idOn);
        $this->assertNull($booking->fresh()->departureSummary()['actual_departure_at']);
        Queue::assertPushedOn('telemetry', DispatchLegTelemetryJob::class);
        $dispatchEvent = $booking->trackingEvents()->reorder('event_timestamp', 'desc')->orderByDesc('id')->first();
        $this->assertNotNull($dispatchEvent);
        $this->assertStringContainsString('dispatched from Origin Pickup', $dispatchEvent->event_name);
        $this->assertSame('declared_origin', $dispatchEvent->location_source);
        $this->assertFalse($dispatchEvent->hasPositionEvidence());
        $this->assertEqualsWithDelta(-6.2088, (float) $dispatchEvent->latitude, 0.0001);
        $this->assertEqualsWithDelta(106.8456, (float) $dispatchEvent->longitude, 0.0001);

        $truckSteps = 8; // Serialized step count from an older worker.
        $leg1->fresh()->update(['telemetry_started_at' => now()->subHour(), 'telemetry_duration_ms' => 75000]);
        $arrivalEvents = $booking->trackingEvents()->where('event_type', 'leg_arrived');
        $escrow = $booking->escrowLedger()->sole();
        $before = $escrow->getAttributes();
        $noticeCount = Notification::sent($customer, ShipmentStatusNotification::class)->count();

        $payload = serialize(new DispatchLegTelemetryJob($leg1->id, $truckSteps, $truckSteps));
        unserialize($payload)->handle();
        unserialize($payload)->handle();
        $frame = app(LiveTelemetryCacheService::class)->getForBooking($booking->id);
        $this->assertEquals(1.0, $frame['fraction']);
        $this->assertEquals(75000, $frame['duration_ms']);
        $this->assertSame(OpsShipmentLeg::STATUS_IN_TRANSIT, $frame['status']);
        app(LiveTelemetryCacheService::class)->recordLegStep($leg1, [
            ...$frame, 'status' => OpsShipmentLeg::STATUS_ARRIVED_HUB,
        ]);
        $this->assertSame(OpsShipmentLeg::STATUS_IN_TRANSIT,
            app(LiveTelemetryCacheService::class)->getForBooking($booking->id)['status']);
        $this->assertSame(OpsShipmentLeg::STATUS_IN_TRANSIT, $leg1->fresh()->status);
        $this->assertNull($leg1->fresh()->arrived_at);
        $this->assertSame(OpsShipmentLeg::STATUS_ASSIGNED, $leg2->fresh()->status);
        $this->assertSame($before, $escrow->fresh()->getAttributes());
        $this->assertSame(0, $arrivalEvents->count());
        $this->assertCount($noticeCount, Notification::sent($customer, ShipmentStatusNotification::class));
        $this->artisan('telemetry:simulate', ['--delay' => 0])->assertFailed();

        config(['telemetry.uas_arrivals' => true, 'queue.default' => 'redis']);
        $this->assertNull($legService->completeLegAndAdvanceChain($leg1));
        config(['queue.default' => 'sync']);
        unserialize($payload)->handle();
        unserialize($payload)->handle();
        $this->assertSame(OpsShipmentLeg::STATUS_ARRIVED_HUB, $leg1->fresh()->status);
        $this->assertSame('simulation', $arrivalEvents->sole()->source);
        $this->assertCount($noticeCount + 1, Notification::sent($customer, ShipmentStatusNotification::class));

        // 3. Atomic 1-click Confirm & Dispatch Leg #2
        $this->actingAs($idOn->user, 'operator')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://operator.fastcargo.local/legs/{$leg1->id}/handover-dispatch")
            ->assertRedirect();

        $this->assertSame(OpsShipmentLeg::STATUS_COMPLETED, $leg1->fresh()->status);
        $this->assertSame(OpsShipmentLeg::STATUS_IN_TRANSIT, $leg2->fresh()->status);
        $this->assertTrue($booking->fresh()->departureSummary()['actual_departure_at']->eq($leg2->fresh()->departed_at));

        // Leg #2 arrives in Singapore -> SG Country Operator gets notification & uses 1-click Confirm & Dispatch Leg #3
        $seaSteps = 14;
        $leg2->fresh()->update(['telemetry_started_at' => now()->subHour()]);
        (new DispatchLegTelemetryJob($leg2->id, $seaSteps, $seaSteps))->handle();
        Notification::assertSentTo($sgOn->user, ShipmentStatusNotification::class);

        $this->actingAs($sgOn->user, 'operator')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post("http://operator.fastcargo.local/legs/{$leg2->id}/handover-dispatch")
            ->assertRedirect();

        $this->assertSame(OpsShipmentLeg::STATUS_COMPLETED, $leg2->fresh()->status);
        $this->assertSame(OpsShipmentLeg::STATUS_IN_TRANSIT, $leg3->fresh()->status);

        $leg3->fresh()->update(['telemetry_started_at' => now()->subHour()]);
        // Leg #3 arrives -> direct handover MUST be blocked in favor of mandatory Sign ePOD
        (new DispatchLegTelemetryJob($leg3->id, $truckSteps, $truckSteps))->handle();
        $this->assertSame(OpsShipmentLeg::STATUS_ARRIVED_HUB, $leg3->fresh()->status);

        $blocked = false;
        try {
            $legService->confirmHandover($leg3->fresh(), $sgOn);
        } catch (ValidationException) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'confirmHandover on LAST_MILE must be blocked in favor of Sign ePOD');

        // 4. Country Operator (SG) can open and submit ePOD form -> marks DELIVERED & redirects to country booking page
        $this->actingAs($sgOn->user, 'operator')
            ->get("http://operator.fastcargo.local/epod/{$booking->id}")
            ->assertStatus(200);

        $epodUrl = "http://operator.fastcargo.local/epod/{$booking->id}";
        $recipient = [
            'recipient_name' => 'Tan Wei Ming',
            'recipient_relation' => 'CONSIGNEE',
            'recipient_phone' => '+6591234567',
            'latitude' => 1.3048,
            'longitude' => 103.8318,
        ];
        $this->actingAs($idOn->user, 'operator')->get($epodUrl)->assertForbidden();

        $this->actingAs($sgOn->user, 'operator')
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->from($epodUrl)
            ->post($epodUrl, $recipient)
            ->assertSessionHasErrors('signature_data');
        $this->assertDatabaseMissing('ops_epods', ['cargo_booking_id' => $booking->id]);

        $signature = imagecreatetruecolor(24, 12);
        imagefill($signature, 0, 0, imagecolorallocate($signature, 255, 255, 255));
        imageline($signature, 2, 7, 21, 3, imagecolorallocate($signature, 15, 23, 42));
        ob_start();
        imagepng($signature);

        $this->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post($epodUrl, [
                ...$recipient,
                'signature_data' => 'data:image/png;base64,'.base64_encode(ob_get_clean()),
            ])
            ->assertRedirect(route('operator.bookings.show', $booking->id));

        $this->assertSame(OpsCargoBooking::STATUS_DELIVERED, $booking->fresh()->cargo_status);
        $this->assertSame(OpsShipmentLeg::STATUS_COMPLETED, $leg3->fresh()->status);
        $this->assertDatabaseHas('ops_epods', ['cargo_booking_id' => $booking->id, 'recipient_relation' => 'CONSIGNEE']);
        $this->assertDatabaseHas('adm_immutable_audit_trails', [
            'action' => 'EPOD_SIGNED',
            'target_id' => (string) $booking->epod->id,
        ]);

        // Regression check: Unified Dashboard renders HTTP 200 even when incident escalations exist
        OpsIncidentEscalation::create([
            'incident_ticket_no' => 'INC-TEST-001',
            'cargo_booking_id' => $booking->id,
            'reporter_operator_id' => $idOn->id,
            'reported_by_role' => 'OPERATOR',
            'incident_type' => 'CUSTOMS_DELAY',
            'approval_status' => OpsIncidentEscalation::STATUS_PENDING_REVIEW,
        ]);

        $this->actingAs($idOn->user, 'operator')
            ->get('http://operator.fastcargo.local/dashboard')
            ->assertStatus(200);
    }

    public function test_fleet_location_updated_broadcasts_full_animator_and_legs_payload(): void
    {
        $telemetry = new OpsFleetTelemetry([
            'device_id' => 'GPS-TEST1234',
            'latitude' => -6.2,
            'longitude' => 106.8,
            'speed_knots' => 42.0,
            'heading_degrees' => 90.0,
            'recorded_at' => now(),
        ]);

        $event = new FleetLocationUpdated($telemetry, [
            'cargo_booking_id' => 'booking-1',
            'tracking_number' => 'RPN-TEST',
            'cargo_status' => 'IN_TRANSIT',
            'leg_id' => 'leg-1',
            'geometry' => [[106.8, -6.2], [106.9, -6.1]],
            'started_at' => '2026-11-25T10:00:00Z',
            'duration_ms' => 10000,
            'fraction' => 0.5,
            'legs' => [['id' => 'leg-1', 'sequence_order' => 1, 'status' => 'IN_TRANSIT']],
        ]);

        $payload = $event->broadcastWith();
        $this->assertSame('IN_TRANSIT', $payload['cargo_status']);
        $this->assertSame([[106.8, -6.2], [106.9, -6.1]], $payload['geometry']);
        $this->assertSame('2026-11-25T10:00:00Z', $payload['started_at']);
        $this->assertSame(10000, $payload['duration_ms']);
        $this->assertSame(0.5, $payload['fraction']);
        $this->assertCount(1, $payload['legs']);
    }

    public function test_country_operator_can_lookup_country_scoped_waybills_via_scanner(): void
    {
        $this->seed(PortSeeder::class);
        $this->seed(UserSeeder::class);
        $this->seed(AseanCountryOperatorSeeder::class);

        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $idOn = User::where('email', 'operator.id@fastcargo.com')->firstOrFail()->operatorProfile;
        $sgOn = User::where('email', 'operator.sg@fastcargo.com')->firstOrFail()->operatorProfile;
        $thOn = User::where('email', 'operator.th@fastcargo.com')->firstOrFail()->operatorProfile;

        $booking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-SCAN-COUNTRY-01',
            'shipper_id' => $customer->id,
            'service_tier' => 'REGULAR',
            'booking_type' => 'RETAIL_LCL',
            'cargo_type' => 'GENERAL_CARGO',
            'origin_hub_id' => 'IDJKT',
            'destination_hub_id' => 'SGSIN',
            'origin_lat' => -6.2088,
            'origin_lng' => 106.8456,
            'destination_lat' => 1.3048,
            'destination_lng' => 103.8318,
            'total_weight_kg' => 30,
            'total_volume_cbm' => 0.2,
            'declared_goods_value' => 12000000,
            'cargo_status' => OpsCargoBooking::STATUS_BOOKED,
        ]);

        $leg1 = OpsShipmentLeg::create([
            'id' => (string) Str::uuid(),
            'cargo_booking_id' => $booking->id,
            'sequence_order' => 1,
            'leg_type' => OpsShipmentLeg::TYPE_FIRST_MILE,
            'from_hub_id' => 'IDJKT',
            'to_hub_id' => 'IDJKT',
            'transport_mode' => OpsShipmentLeg::MODE_TRUCK,
            'leg_fee_idr' => 150000,
            'status' => OpsShipmentLeg::STATUS_ASSIGNED,
        ]);

        $leg2 = OpsShipmentLeg::create([
            'id' => (string) Str::uuid(),
            'cargo_booking_id' => $booking->id,
            'sequence_order' => 2,
            'leg_type' => OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL,
            'from_hub_id' => 'IDJKT',
            'to_hub_id' => 'SGSIN',
            'transport_mode' => OpsShipmentLeg::MODE_SEA,
            'leg_fee_idr' => 350000,
            'status' => OpsShipmentLeg::STATUS_ASSIGNED,
        ]);

        $leg3 = OpsShipmentLeg::create([
            'id' => (string) Str::uuid(),
            'cargo_booking_id' => $booking->id,
            'sequence_order' => 3,
            'leg_type' => OpsShipmentLeg::TYPE_LAST_MILE,
            'from_hub_id' => 'SGSIN',
            'to_hub_id' => 'SGSIN',
            'transport_mode' => OpsShipmentLeg::MODE_TRUCK,
            'leg_fee_idr' => 120000,
            'status' => OpsShipmentLeg::STATUS_ASSIGNED,
        ]);

        AdmInvoice::create([
            'invoice_number' => 'INV-SCAN-COUNTRY-01',
            'cargo_booking_id' => $booking->id,
            'base_freight_amount' => 620000,
            'insurance_amount' => 50000,
            'handling_fee_amount' => 100000,
            'tax_amount' => 0,
            'total_invoice_amount' => 770000,
            'payment_status' => AdmInvoice::STATUS_PAID_SETTLED,
            'paid_at' => now(),
            'due_date' => now()->addDays(3),
        ]);

        app(\App\Modules\Shared\Services\ShipmentPickup::class)->ready($customer, $booking->id, 0);
        $this->actingAs($idOn->user, 'operator')
            ->getJson('http://operator.fastcargo.local/scanner/lookup?code=RPN-SCAN-COUNTRY-01')
            ->assertJsonFragment(['key' => 'pickup'])->assertJsonMissing(['key' => 'dispatch']);
        app(\App\Modules\Shared\Services\ShipmentPickup::class)->inspect($idOn->user, $booking->id, 1, 'accepted', null);

        // Indonesia Country Operator can scan and receives country-scoped detail & dispatch links.
        $idResponse = $this->actingAs($idOn->user, 'operator')
            ->getJson('http://operator.fastcargo.local/scanner/lookup?code=RPN-SCAN-COUNTRY-01');

        $idResponse->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('booking.tracking_number', 'RPN-SCAN-COUNTRY-01')
            ->assertJsonPath('booking.detail_url', route('operator.bookings.show', $booking->id, false))
            ->assertJsonPath('active_leg.id', $leg1->id);

        $idActions = collect($idResponse->json('actions'));
        $this->assertTrue($idActions->contains(fn (array $act): bool => $act['key'] === 'dispatch'
            && $act['url'] === route('operator.legs.dispatch', $leg1->id, false)));

        // Unrelated Country Operator (TH) is blocked by country isolation.
        $this->actingAs($thOn->user, 'operator')
            ->getJson('http://operator.fastcargo.local/scanner/lookup?code=RPN-SCAN-COUNTRY-01')
            ->assertStatus(403)
            ->assertJsonPath('success', false);

        // Once Leg #1 & #2 complete and Leg #3 arrives in Singapore, SG Country Operator receives ePOD action.
        $leg1->update(['status' => OpsShipmentLeg::STATUS_COMPLETED]);
        $leg2->update(['status' => OpsShipmentLeg::STATUS_COMPLETED]);
        $leg3->update(['status' => OpsShipmentLeg::STATUS_ARRIVED_HUB]);

        $sgResponse = $this->actingAs($sgOn->user, 'operator')
            ->getJson('http://operator.fastcargo.local/scanner/lookup?code=https://fastcargo.local/track/RPN-SCAN-COUNTRY-01');

        $sgResponse->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('active_leg.id', $leg3->id);

        $sgActions = collect($sgResponse->json('actions'));
        $this->assertTrue($sgActions->contains(fn (array $act): bool => $act['key'] === 'epod'
            && $act['url'] === route('operator.epod.form', $booking->id, false)));
    }
}
