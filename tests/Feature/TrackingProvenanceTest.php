<?php

namespace Tests\Feature;

use App\Jobs\DispatchLegTelemetryJob;
use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\Services\Maps\BaseMapBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TrackingProvenanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Notification::fake();
        Queue::fake();
    }

    public function test_timeline_is_ordered_by_occurrence_then_id_and_private_in_api_portal_and_public_html(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 30)->setTime(9, 30));
        $customer = User::whereEmail('customer@example.com')->sole();
        $operator = User::whereEmail('operator.id@fastcargo.com')->sole();
        $foreign = User::whereEmail('operator.th@fastcargo.com')->sole();
        $admin = User::whereEmail('admin@fastcargo.internal')->sole();
        $other = User::factory()->create(['user_type' => 'RETAIL_CUSTOMER', 'status' => 'ACTIVE']);
        $operator->update(['name' => 'Private Tracker T02']);
        $booking = $this->paidBooking($customer, 'FC-T02-ORDER');
        $path = "/api/shipments/{$booking->id}/tracking";
        $later = $this->api('POST', $path, $operator, [
            'event_name' => "Checked by {$operator->name}",
            'event_timestamp' => '2026-11-30T14:00:00+07:00', 'location_name' => 'Private tracker location',
            'latitude' => 3.1234567, 'longitude' => 104.1234567,
        ])->assertCreated()->assertJsonPath('data.actor_user_id', $operator->id)
            ->assertJsonPath('data.event_timestamp', '2026-11-30T07:00:00.000000Z')->json('data.id');

        $earlier = $this->api('POST', $path, $operator, [
            'event_name' => 'Inspection delay logged', 'event_timestamp' => '2026-11-30T06:00:00Z',
        ])->assertCreated()->assertJsonPath('data.latitude', null)
            ->assertJsonPath('data.recorded_at', now()->toISOString())->json('data.id');
        $tie = $this->api('POST', $path, $operator, [
            'event_name' => 'Second note for the same occurrence', 'event_timestamp' => '2026-11-30T06:00:00+00:00',
        ])->assertCreated()->json('data.id');
        $this->api('POST', $path, $operator, ['event_name' => 'One coordinate', 'latitude' => 3])
            ->assertUnprocessable()->assertJsonValidationErrors('longitude');

        $legacy = DB::table('ops_tracking_events')->insertGetId([
            'cargo_booking_id' => $booking->id,
            'event_name' => "Legacy note by {$operator->name}", 'current_status' => 'BOOKED',
            'operator_id' => $operator->operatorProfile->id, 'event_timestamp' => null,
            'created_at' => '2026-11-30 06:30:00', 'latitude' => -6.1050, 'longitude' => 106.8847,
        ]);
        $expected = [$later, $legacy, $tie, $earlier];

        $owner = $this->api('GET', $path, $customer)->assertOk()
            ->assertJsonPath('data.0.actor_role', 'operator')
            ->assertJsonPath('data.0.event_name', __('tracking.manual_milestone'))
            ->assertJsonPath('data.0.location_name', null)
            ->assertJsonPath('data.0.latitude', null)
            ->assertJsonPath('data.1.source', null)
            ->assertJsonPath('data.1.event_timestamp', null)
            ->assertJsonPath('data.1.recorded_at', '2026-11-30T06:30:00.000000Z')
            ->assertJsonPath('data.1.actor_role', 'operator')
            ->assertJsonPath('data.1.longitude', null)
            ->assertDontSee($operator->name)->assertDontSee($operator->id)
            ->assertDontSee('actor_user_id')->assertDontSee('actor_name')->assertDontSee('operator_id');
        $this->assertSame($expected, array_column($owner->json('data'), 'id'));
        foreach ([$operator, $admin] as $staff) {
            $this->api('GET', $path, $staff)->assertOk()
                ->assertJsonPath('data.0.actor_name', $operator->name)
                ->assertJsonPath('data.0.location_source', 'operator_report')
                ->assertJsonPath('data.0.location_name', 'Private tracker location')
                ->assertJsonPath('data.1.actor_name', $operator->name)
                ->assertJsonPath('data.1.location_source', null);
        }
        foreach ([$other, $foreign] as $outside) {
            $this->api('GET', $path, $outside)->assertNotFound();
        }

        $this->flushHeaders();
        $customerUrl = "http://customer.fastcargo.local/tracking/{$booking->id}";
        $private = $this->actingAs($customer, 'customer')->get($customerUrl)->assertOk();
        $this->assertSame($expected, $private->viewData('booking')->trackingEvents->modelKeys());
        $this->assertSame($expected, array_column($private->viewData('liveSnapshot')['events'], 'id'));
        $live = $this->getJson("$customerUrl/live")->assertOk()->assertDontSee('actor_name')->assertDontSee($operator->id);
        $this->assertSame($expected, array_column($live->json('events'), 'id'));
        $this->flushSession();
        $this->actingAs($other, 'customer')->get($customerUrl)->assertNotFound();
        $publicUrl = "http://fastcargo.local/track/{$booking->tracking_number}";
        $public = $this->get($publicUrl)->assertOk()->assertSee(__('tracking.legacy_milestone'));
        $this->assertSame($expected, $public->viewData('booking')->trackingEvents->modelKeys());
        foreach ([$private, $public, $this->getJson("$publicUrl/live")->assertOk()] as $response) {
            $response->assertDontSee($operator->name)->assertDontSee($operator->id)
                ->assertDontSee('Private tracker location')->assertDontSee('3.1234567');
        }
    }

    public function test_admin_hold_decision_and_refund_preserve_gps_and_hub_pin(): void
    {
        $customer = User::whereEmail('customer@example.com')->sole();
        $operator = User::whereEmail('operator.id@fastcargo.com')->sole();
        $admin = User::whereEmail('admin@fastcargo.internal')->sole();
        $booking = $this->paidBooking($customer, 'FC-T02-PIN');
        $booking->update(['cargo_status' => 'SAILING']);
        $leg = $booking->shipmentLegs()->create([
            'sequence_order' => 1, 'leg_type' => OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL,
            'transport_mode' => 'SEA', 'from_hub_id' => 'IDJKT', 'to_hub_id' => 'SGSIN',
            'status' => OpsShipmentLeg::STATUS_IN_TRANSIT, 'departed_at' => now()->subHour(),
            'leg_fee_idr' => 100000, 'telemetry_started_at' => now()->subSeconds(3), 'telemetry_duration_ms' => 45000,
        ]);
        $hub = Port::findOrFail('SGSIN');
        $checkpoint = $booking->trackingEvents()->create([
            'event_name' => 'Hub handover recorded', 'event_type' => 'leg_handed_over', 'source' => 'operator',
            'actor_role' => 'operator', 'actor_user_id' => $operator->id, 'event_timestamp' => now()->subHours(2),
            'current_status' => 'SAILING', ...OpsTrackingEvent::hubLocation($hub),
        ]);
        $booking->trackingEvents()->create([
            'event_name' => 'Legacy refund with old origin coordinates', 'current_status' => 'SAILING',
            'event_timestamp' => now()->subMinutes(10), 'latitude' => -6.1050, 'longitude' => 106.8847,
        ]);
        $hubPin = [(float) $hub->latitude, (float) $hub->longitude];
        $this->assertSame($hubPin, $this->mapPosition($booking));

        $cache = app(LiveTelemetryCacheService::class);
        $frame = ['leg_id' => $leg->id, 'position_source' => 'device_gps', 'latitude' => 2.25, 'longitude' => 104.75,
            'step' => 3, 'total_steps' => 10, 'recorded_at' => now()->toIso8601String()];
        $cache->recordLegStep($leg, $frame);
        $booking->update(['cargo_status' => 'WEATHER_HOLD']);
        $hold = $this->incident($booking, 'ESC-T02-HOLD', 'WEATHER_HOLD');
        $url = "http://admin.fastcargo.local/shipments/{$booking->id}";
        $this->actingAs($admin, 'admin')->withHeader('Sec-Fetch-Site', 'same-origin');
        $beforeDecision = $this->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('"currentPos":[2.25,104.75]', str_replace('\u0022', '"', $beforeDecision));
        $this->getJson("$url/live")->assertOk()->assertJsonPath('live.latitude', 2.25)->assertJsonPath('live.longitude', 104.75);
        $this->post("http://admin.fastcargo.local/incidents/{$hold->id}/approve")->assertRedirect()->assertSessionHasNoErrors();
        $this->getJson("$url/live")->assertOk()->assertJsonPath('live', $frame)->assertJsonPath('cargo_status', 'SAILING');
        Queue::assertPushed(DispatchLegTelemetryJob::class, fn ($job) => $job->legId === $leg->id && $job->totalSteps === 1);
        $this->assertSame([2.25, 104.75], $this->mapPosition($booking));
        $this->assertSame($checkpoint->id, $booking->positionEvents()->firstOrFail()->id);

        $refund = $this->incident($booking, 'ESC-T02-REFUND', 'DAMAGE_CLAIM');
        $booking->update(['cargo_status' => 'CLAIM_HOLD']);
        $this->post("http://admin.fastcargo.local/incidents/{$refund->id}/refund")
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->getJson("$url/live")->assertOk()->assertJsonPath('live', $frame)->assertJsonPath('cargo_status', 'CANCELLED');
        $this->assertSame([2.25, 104.75], $this->mapPosition($booking));
        $afterRefund = $this->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('"currentPos":[2.25,104.75]', str_replace('\u0022', '"', $afterRefund));
        $cache->forgetBooking($booking->id);
        $this->assertSame($hubPin, $this->mapPosition($booking));
        $this->get($url)->assertOk()->assertSee('Hub handover recorded')->assertSee($hub->name)
            ->assertSee($admin->name)->assertSee('ESC-T02-HOLD');

        foreach (['incident_approved', 'transit_resumed', 'refund_approved'] as $type) {
            $event = $booking->trackingEvents()->where('event_type', $type)->sole();
            $this->assertSame('administrative', $event->source);
            $this->assertSame($admin->id, $event->actor_user_id);
            $this->assertNull($event->latitude);
            $this->assertNull($event->longitude);
            $this->assertNull($event->location_source);
        }
    }

    private function api(string $method, string $path, User $user, array $data = [])
    {
        Auth::forgetGuards();

        return $this->json($method, $path, $data, ['Authorization' => 'Bearer '.$user->createToken('t02')->plainTextToken]);
    }

    private function paidBooking(User $customer, string $number): OpsCargoBooking
    {
        $booking = OpsCargoBooking::create([
            'tracking_number' => $number, 'shipper_id' => $customer->id, 'origin_hub_id' => 'IDJKT',
            'destination_hub_id' => 'SGSIN', 'cargo_type' => 'GENERAL_CARGO', 'cargo_status' => 'BOOKED',
            'total_weight_kg' => 10, 'total_volume_cbm' => 1, 'declared_goods_value' => 100000,
        ]);
        $booking->invoices()->create([
            'invoice_number' => "INV-$number", 'user_id' => $customer->id, 'total_invoice_amount' => 100000,
            'currency' => 'IDR', 'due_date' => now()->addDay(), 'payment_status' => AdmInvoice::STATUS_PAID_SETTLED,
        ]);
        $booking->escrowLedger()->create([
            'total_paid_amount' => 100000, 'milestone_1_pickup_amount' => 30000, 'milestone_2_sailing_amount' => 40000,
            'milestone_3_delivered_amount' => 30000, 'escrow_status' => AdmEscrowLedger::STATUS_HELD_IN_ESCROW,
        ]);

        return $booking;
    }

    private function incident(OpsCargoBooking $booking, string $ticket, string $type): OpsIncidentEscalation
    {
        return OpsIncidentEscalation::create([
            'cargo_booking_id' => $booking->id, 'incident_ticket_no' => $ticket, 'incident_type' => $type,
            'detected_at' => now(), 'sla_response_minutes' => 60, 'approval_status' => 'PENDING_REVIEW',
        ]);
    }

    private function mapPosition(OpsCargoBooking $booking): array
    {
        $booking = $booking->fresh(['trackingEvents', 'positionEvents', 'shipmentLegs']);
        [$markers] = app(BaseMapBuilder::class)->mapBookingsToMarkers(collect([$booking]), fn () => '/', 'Details');

        return [$markers[0]['lat'], $markers[0]['lng']];
    }
}
