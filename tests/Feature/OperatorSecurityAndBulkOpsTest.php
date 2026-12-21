<?php

namespace Tests\Feature;

use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\UserTimezoneService;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperatorSecurityAndBulkOpsTest extends TestCase
{
    use RefreshDatabase;

    private const OPERATOR_URL = 'http://operator.fastcargo.local';

    public function test_manual_milestone_records_an_event_without_changing_execution_or_escrow(): void
    {
        $this->seed();
        Notification::fake();
        Queue::fake();
        [$booking, $leg] = $this->paidBookingAndLeg();
        $operator = User::where('email', 'operator.id@fastcargo.com')->firstOrFail();
        $url = self::OPERATOR_URL.'/tracking/'.$booking->id.'/event';
        $event = ['event_name' => 'Load inspected', 'latitude' => -6.13, 'longitude' => 106.66];
        $this->actingAs($operator, 'operator')->withHeader('Sec-Fetch-Site', 'same-origin');

        $this->postJson($url, [...$event, 'current_status' => 'SAILING'])->assertUnprocessable()->assertJsonValidationErrors('current_status');
        $this->assertFalse($booking->trackingEvents()->exists());
        $this->post($url, $event)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Load inspected', $booking->trackingEvents()->sole()->event_name);
        $this->assertSame(OpsCargoBooking::STATUS_BOOKED, $booking->fresh()->cargo_status);
        $this->assertSame(OpsShipmentLeg::STATUS_ASSIGNED, $leg->fresh()->status);
        $this->assertNull($booking->escrowLedger()->sole()->milestone_1_released_at);
        $this->assertNull($booking->escrowLedger()->sole()->milestone_2_released_at);
    }

    public function test_weather_incident_notifies_admins_and_pauses_escrow_and_sla(): void
    {
        $this->seed();
        Queue::fake();
        Notification::fake();
        [$booking, $leg] = $this->paidBookingAndLeg();
        $operator = User::where('email', 'operator.id@fastcargo.com')->firstOrFail();
        $admins = User::where('user_type', 'ADMIN_USER')->where('status', 'ACTIVE')->get();
        $this->assertNotEmpty($admins);

        $this->actingAs($operator, 'operator')->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post(self::OPERATOR_URL.'/incidents', [
                'cargo_booking_id' => $booking->id,
                'incident_type' => 'WEATHER_HOLD',
                'description' => 'Unsafe weather at departure hub.',
                'requested_amount' => 12345,
            ])->assertRedirect(self::OPERATOR_URL.'/incidents')->assertSessionHasNoErrors();

        $this->assertSame(OpsCargoBooking::STATUS_WEATHER_HOLD, $booking->fresh()->cargo_status);
        $this->assertSame(AdmEscrowLedger::STATUS_DISPUTE_FROZEN, $booking->escrowLedger()->sole()->escrow_status);
        $this->assertNotNull($leg->fresh()->sla_paused_at);
        $this->assertDatabaseHas('ops_incident_escalations', ['cargo_booking_id' => $booking->id, 'requested_amount' => 12345]);
        $admins->each(fn (User $admin) => Notification::assertSentTo($admin, ShipmentStatusNotification::class));
    }

    public function test_bulk_dispatch_processes_an_eligible_leg_and_reports_a_customs_hold_in_indonesian(): void
    {
        $this->seed();
        Notification::fake();
        Queue::fake();

        [$readyBooking, $readyLeg] = $this->paidBookingAndLeg();
        [$heldBooking, $heldLeg] = $this->paidBookingAndLeg();
        $heldLeg->update(['customs_status' => 'CUSTOMS_HOLD']);
        $heldBooking->update(['cargo_status' => 'CUSTOMS_HOLD']);
        $operator = User::where('email', 'operator.id@fastcargo.com')->firstOrFail();

        $this->confirmTestPickup($readyBooking, $operator);

        $this->actingAs($operator, 'operator')->withSession(['locale' => 'id'])
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->postJson(self::OPERATOR_URL.'/legs/bulk-action', [
                'action' => 'dispatch_batch',
                'leg_ids' => [$readyLeg->id, $heldLeg->id],
            ])->assertOk()->assertJsonPath('processed', 1)->assertJsonPath('skipped', 1)
            ->assertSee('1 berhasil, 1 dilewati');

        $this->assertSame(OpsShipmentLeg::STATUS_IN_TRANSIT, $readyLeg->fresh()->status);
        $this->assertSame(OpsShipmentLeg::STATUS_ASSIGNED, $heldLeg->fresh()->status);
        $this->assertSame('CUSTOMS_HOLD', $heldBooking->fresh()->cargo_status);
    }

    public function test_air_manifest_requires_departure_and_arrival_actions_before_seal_verification(): void
    {
        $this->seed();
        $this->freezeSecond();
        Notification::fake();
        Queue::fake();

        [$booking, $leg] = $this->paidBookingAndLeg();
        $originOperator = User::where('email', 'operator.id@fastcargo.com')->firstOrFail();
        $destinationOperator = User::where('email', 'operator.sg@fastcargo.com')->firstOrFail();
        $manifest = OpsManifest::create([
            'manifest_number' => 'AIR-OPERATOR-TEST',
            'origin_port_id' => 'APCGK',
            'destination_port_id' => 'APSIN',
            'vessel_or_vehicle_name' => 'FastCargo Flight',
            'voyage_number' => 'FC123',
            'transport_mode' => 'AIR',
            'departure_eta' => now()->addDay(),
            'arrival_eta' => now()->addDays(2),
            'status' => OpsManifest::STATUS_PREPARING,
        ])->refresh();
        $manifestUrl = self::OPERATOR_URL.'/manifests/'.$manifest->id;
        $legUrl = self::OPERATOR_URL.'/legs/'.$leg->id;
        $allocation = [
            'shipment_leg_id' => $leg->id,
            'container_serial_number' => 'FC123',
            'container_type' => 'DRY_20FT',
        ];

        $this->actingAs($originOperator, 'operator')->withHeader('Sec-Fetch-Site', 'same-origin')->from($manifestUrl);
        $this->post($manifestUrl.'/assign-leg', $allocation)->assertRedirect($manifestUrl)->assertSessionHasNoErrors();
        $this->assertSame($manifest->id, $leg->fresh()->manifest_id);
        $originalDeparture = $manifest->departure_eta;
        $this->assertTrue($leg->fresh()->expected_departure_at->eq($originalDeparture));
        $this->assertNull($leg->fresh()->departed_at);
        $this->post($legUrl.'/dispatch')->assertSessionHasErrors('leg');
        $this->assertSame(OpsShipmentLeg::STATUS_ASSIGNED, $leg->fresh()->status);
        $this->assertSame(OpsManifest::STATUS_PREPARING, $manifest->fresh()->status);

        $item = $manifest->manifestItems()->sole();
        $this->delete($manifestUrl.'/items/'.$item->id)->assertRedirect($manifestUrl)->assertSessionHasNoErrors();
        $this->assertNull($leg->fresh()->manifest_id);
        $this->assertNull($leg->fresh()->expected_departure_at);
        $this->assertTrue($leg->fresh()->original_expected_departure_at->eq($originalDeparture));
        $this->assertFalse($manifest->manifestItems()->exists());
        $this->post($manifestUrl.'/assign-leg', $allocation)->assertSessionHasNoErrors();
        $revisedDeparture = now()->addDays(3);
        $revisedArrival = now()->addDays(4);
        $revision = [
            'vessel_or_vehicle_name' => $manifest->vessel_or_vehicle_name, 'voyage_number' => $manifest->voyage_number,
            'departure_eta' => $revisedDeparture->toIso8601String(), 'arrival_eta' => $revisedArrival->toIso8601String(),
            'max_weight_kg' => 10000, 'max_volume_cbm' => 33, 'segregation_type' => 'GENERAL',
        ];
        $this->put($manifestUrl, $revision)->assertRedirect()->assertSessionHasNoErrors();
        $this->put($manifestUrl, $revision)->assertRedirect()->assertSessionHasNoErrors();
        $changes = DB::table('adm_immutable_audit_trails')
            ->where('target_id', $leg->id)->where('action', 'LEG_MANIFEST_SCHEDULE_CHANGED');
        $this->assertSame(4, $changes->count());
        $audit = $changes->latest('id')->first();
        $this->assertSame($originOperator->id, $audit->actor_id);
        $this->assertSame($manifest->id, json_decode($audit->after, true)['manifest_id']);
        $this->assertSame($originalDeparture->toIso8601String(), json_decode($audit->before, true)['expected_departure_at']);
        $this->assertSame($revisedDeparture->toIso8601String(), json_decode($audit->after, true)['expected_departure_at']);
        $this->assertTrue($leg->fresh()->scheduled_arrival_at->eq($revisedArrival));
        $this->assertNull($leg->fresh()->departed_at);
        $this->post($manifestUrl.'/seal', ['origin_seal_number' => 'FC-SEAL-BASE'])->assertSessionHasNoErrors();
        $this->assertSame(OpsManifest::STATUS_LOCKED_SEALED, $manifest->fresh()->status);
        $this->assertSame(4, $changes->count());

        $this->actingAs($destinationOperator, 'operator')->post($manifestUrl.'/depart')->assertForbidden();
        $this->actingAs($originOperator, 'operator')->post($manifestUrl.'/depart')->assertSessionHasErrors();
        $this->assertSame(OpsManifest::STATUS_LOCKED_SEALED, $manifest->fresh()->status);
        $this->assertNull($leg->fresh()->departed_at);
        $this->confirmTestPickup($booking, $originOperator);
        $this->actingAs($originOperator, 'operator')->post($manifestUrl.'/depart')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(OpsManifest::STATUS_SAILING, $manifest->fresh()->status);
        $this->assertSame(OpsShipmentLeg::STATUS_IN_TRANSIT, $leg->fresh()->status);
        $this->post($manifestUrl.'/arrive')->assertForbidden();

        $this->actingAs($destinationOperator, 'operator')->post($manifestUrl.'/arrive')->assertSessionHasNoErrors();
        $this->post($manifestUrl.'/arrive')->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('adm_immutable_audit_trails')
            ->where('target_id', $manifest->id)->where('action', 'MANIFEST_ARRIVED')->count());
        $arrival = $booking->trackingEvents()->where('event_type', 'leg_arrived')->sole();
        $this->assertSame('operator', $arrival->source);
        $this->assertSame($destinationOperator->id, $arrival->actor_user_id);
        $this->assertSame(OpsManifest::STATUS_ARRIVED, $manifest->fresh()->status);
        $this->assertSame(OpsShipmentLeg::STATUS_ARRIVED_HUB, $leg->fresh()->status);
        $this->post($legUrl.'/handover')->assertSessionHasErrors('leg');
        $this->post($manifestUrl.'/arrival-seal', ['arrival_seal_number' => 'INCORRECT'])
            ->assertRedirect($manifestUrl)->assertSessionHas('error');

        $this->assertSame('SEAL_TAMPER_ALERT', $manifest->fresh()->seal_status);
        $this->assertSame(OpsCargoBooking::STATUS_CLAIM_HOLD, $booking->fresh()->cargo_status);
        $this->assertSame(AdmEscrowLedger::STATUS_DISPUTE_FROZEN, $booking->escrowLedger()->sole()->escrow_status);
        $this->assertNotNull($leg->fresh()->sla_paused_at);
        $this->assertDatabaseHas('adm_immutable_audit_trails', ['action' => 'SEAL_TAMPER_ALERT', 'target_id' => $manifest->id]);

        // Change only the source row to verify that private reads use the stored leg snapshot.
        $manifest->update(['scheduled_etd' => now()->addDays(6)]);
        $customer = $booking->shipper;
        $zone = app(UserTimezoneService::class)->resolve($customer);
        $this->actingAs($customer, 'customer')->get("http://customer.fastcargo.local/tracking/{$booking->id}")
            ->assertOk()->assertSee($revisedDeparture->copy()->tz($zone)->format('d M Y, H:i T'))
            ->assertSee('Actual departure from origin hub');
        $token = $customer->createToken('schedule-test')->plainTextToken;
        Auth::forgetGuards();
        $this->getJson("/api/shipments/{$booking->id}/tracking", ['Authorization' => 'Bearer '.$token])->assertOk()
            ->assertJsonPath('departure.original_expected_departure_at', $originalDeparture->toJSON())
            ->assertJsonPath('departure.expected_departure_at', $revisedDeparture->toJSON())
            ->assertJsonPath('departure.actual_departure_at', now()->toJSON())
            ->assertJsonPath('arrival.actual_arrival_at', null)
            ->assertJsonFragment([
                'event_name' => "Leg #1 (INTERNATIONAL_LINEHAUL / AIR) manifest-departed from {$leg->fromHub->name}",
                'event_type' => 'leg_dispatched',
                'source' => 'operator',
                'actor_role' => 'operator',
                'location_source' => 'hub',
                'location_hub_id' => $leg->from_hub_id,
            ]);
    }

    /** @return array{OpsCargoBooking, OpsShipmentLeg} */
    private function paidBookingAndLeg(): array
    {
        $booking = OpsCargoBooking::create([
            'tracking_number' => 'RPN-'.Str::upper(Str::random(10)),
            'shipper_id' => User::where('email', 'customer@example.com')->value('id'),
            'origin_hub_id' => 'APCGK',
            'destination_hub_id' => 'APSIN',
            'cargo_type' => 'GENERAL_CARGO',
            'cargo_status' => OpsCargoBooking::STATUS_BOOKED,
            'total_weight_kg' => 10,
            'total_volume_cbm' => 1,
            'declared_goods_value' => 1000000,
        ]);
        $booking->invoices()->create([
            'invoice_number' => 'INV-'.Str::upper(Str::random(10)),
            'base_freight_amount' => 100000,
            'insurance_amount' => 0,
            'handling_fee_amount' => 0,
            'tax_amount' => 0,
            'total_invoice_amount' => 100000,
            'payment_status' => AdmInvoice::STATUS_PAID_SETTLED,
            'due_date' => now()->addDay(),
        ]);
        $booking->escrowLedger()->create([
            'total_paid_amount' => 100000,
            'milestone_1_pickup_amount' => 30000,
            'milestone_2_sailing_amount' => 40000,
            'milestone_3_delivered_amount' => 30000,
        ]);
        $leg = $booking->shipmentLegs()->create([
            'sequence_order' => 1,
            'leg_type' => OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL,
            'from_hub_id' => 'APCGK',
            'to_hub_id' => 'APSIN',
            'transport_mode' => OpsShipmentLeg::MODE_AIR,
            'leg_fee_idr' => 100000,
            'status' => OpsShipmentLeg::STATUS_ASSIGNED,
        ]);

        return [$booking, $leg];
    }
}
