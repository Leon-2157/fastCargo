<?php

namespace Tests\Feature;

use App\Jobs\DispatchLegTelemetryJob;
use App\Modules\Operator\Services\LegExecutionService;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ShipmentPickupTest extends TestCase
{
    use RefreshDatabase;

    public function test_portal_inspection_rejection_retry_and_handover_gate(): void
    {
        $this->seed();
        Queue::fake();
        Notification::fake();
        $customer = User::whereEmail('customer@example.com')->sole();
        $other = User::factory()->create(['user_type' => 'RETAIL_CUSTOMER', 'status' => 'ACTIVE']);
        $operator = User::whereEmail('operator.id@fastcargo.com')->sole();
        $destination = User::whereEmail('operator.sg@fastcargo.com')->sole();
        $booking = $this->booking($customer);
        $leg = $booking->shipmentLegs()->create([
            'sequence_order' => 1, 'leg_type' => 'FIRST_MILE', 'transport_mode' => 'TRUCK',
            'from_hub_id' => 'IDJKT', 'to_hub_id' => 'IDJKT', 'status' => 'ASSIGNED',
        ]);
        $customerUrl = "http://customer.fastcargo.local/bookings/{$booking->id}";
        $operatorUrl = "http://operator.fastcargo.local/bookings/{$booking->id}";
        $ready = fn (User $user, int $cycle) => $this->portal('customer', $user)
            ->postJson("$customerUrl/ready-for-pickup", ['pickup_cycle' => $cycle]);
        $inspect = fn (User $user, int $cycle, string $outcome, ?string $reason = null) => $this->portal('operator', $user)
            ->postJson("$operatorUrl/pickup", ['pickup_cycle' => $cycle, 'outcome' => $outcome, 'reason' => $reason]);
        $this->portal('customer', $customer)->get($customerUrl)->assertOk()->assertSee(__('pickup.preparation'));
        $ready($other, 0)->assertNotFound();
        $ready($customer, 0)->assertRedirect();
        $ready($customer, 0)->assertRedirect();
        $inspect($operator, 1, 'accepted')->assertUnprocessable()->assertJsonValidationErrors('pickup');
        $booking->invoice()->create([
            'invoice_number' => 'PICKUP-TEST-INVOICE', 'payment_status' => AdmInvoice::STATUS_PAID_SETTLED,
            'total_invoice_amount' => 10000, 'due_date' => now()->addDay(),
        ]);
        $this->assertNull(app(LegExecutionService::class)->autoStartBooking($booking->fresh()));
        $this->portal('operator', $operator)->postJson("http://operator.fastcargo.local/legs/{$leg->id}/dispatch")
            ->assertUnprocessable()->assertJsonValidationErrors('pickup');
        (new DispatchLegTelemetryJob($leg->id, 1, 1))->handle();
        $this->assertNull($leg->fresh()->departed_at);
        $this->assertNull($leg->fresh()->telemetry_started_at);
        $this->assertEmpty(app(LiveTelemetryCacheService::class)->getForBooking($booking->id));
        Queue::assertNotPushed(DispatchLegTelemetryJob::class);

        $inspect($destination, 1, 'accepted')->assertForbidden();
        $inspect($operator, 1, 'rejected', '   ')->assertUnprocessable()->assertJsonValidationErrors('reason');
        $reason = str_repeat('Repair the damaged outer carton. ', 12);
        $inspect($operator, 1, 'rejected', trim($reason))->assertRedirect();
        $inspect($operator, 1, 'rejected', trim($reason))->assertRedirect();
        $this->portal('customer', $customer)->get($customerUrl)->assertOk()->assertSee(__('pickup.preparation'))->assertSee(trim($reason));
        $ready($customer, 0)->assertUnprocessable();
        $ready($customer, 1)->assertRedirect();
        $inspect($operator, 1, 'accepted')->assertUnprocessable();
        $inspect($operator, 2, 'accepted')->assertRedirect();
        $actual = $booking->fresh()->actual_pickup_at;
        $this->assertNotNull($actual);
        $this->assertSame('PICKED_UP', $booking->fresh()->cargo_status);
        $this->assertNull($leg->fresh()->departed_at);
        $this->travel(1)->minutes();
        $inspect($operator, 2, 'accepted')->assertRedirect();
        $this->assertTrue($actual->eq($booking->fresh()->actual_pickup_at));
        $this->assertSame(1, $booking->trackingEvents()->where('event_type', 'pickup_accepted')->count());
        $this->assertSame(1, $booking->trackingEvents()->where('event_type', 'packing_rejected')->count());
        $this->assertSame(2, $booking->trackingEvents()->where('event_type', 'pickup_ready')->count());
        Notification::assertNothingSent();
        app(LegExecutionService::class)->dispatchLeg($leg, $operator->operatorProfile);
        $this->assertSame('PICKED_UP', $booking->fresh()->cargo_status);
        Queue::assertPushed(DispatchLegTelemetryJob::class, 1);
    }

    public function test_legacy_progress_cancellation_and_delivered_are_preserved(): void
    {
        $this->seed();
        $customer = User::whereEmail('customer@example.com')->sole();
        $booking = $this->booking($customer);
        $portal = "http://customer.fastcargo.local/bookings/{$booking->id}";
        $this->portal('customer', $customer)->postJson("$portal/ready-for-pickup", ['pickup_cycle' => 0])->assertRedirect();
        $this->portal('customer', $customer)->delete($portal)->assertRedirect();
        $this->portal('customer', $customer)->postJson("$portal/ready-for-pickup", ['pickup_cycle' => 0])->assertUnprocessable();
        $this->assertSame('CANCELLED', $booking->fresh()->cargo_status);

        $legacy = $this->booking($customer);
        $legacy->shipmentLegs()->create([
            'sequence_order' => 1, 'leg_type' => 'FIRST_MILE', 'transport_mode' => 'TRUCK',
            'from_hub_id' => 'IDJKT', 'to_hub_id' => 'IDJKT', 'status' => 'IN_TRANSIT',
            'departed_at' => now()->subHour(),
        ]);
        $this->assertTrue($legacy->hasPickupOrLegacyProgress());
        $this->assertNull($legacy->pickupState());
        $this->assertNull($legacy->pickupSummary()['actual_pickup_at']);
        $legacy->update(['cargo_status' => 'DELIVERED']);
        $this->portal('customer', $customer)->postJson("http://customer.fastcargo.local/bookings/{$legacy->id}/ready-for-pickup",
            ['pickup_cycle' => 0])->assertUnprocessable();
    }

    private function booking(User $customer): OpsCargoBooking
    {
        return OpsCargoBooking::create([
            'tracking_number' => 'PICKUP-'.fake()->unique()->numerify('########'), 'shipper_id' => $customer->id,
            'origin_lat' => -6.2088, 'origin_lng' => 106.8456,
            'origin_hub_id' => 'IDJKT', 'destination_hub_id' => 'SGSIN', 'cargo_status' => 'BOOKED',
            'booking_type' => 'RETAIL_LCL', 'cargo_type' => 'GENERAL_CARGO', 'service_tier' => 'REGULAR',
            'total_weight_kg' => 10, 'total_volume_cbm' => 0.1, 'declared_goods_value' => 10000,
        ]);
    }

    private function portal(string $guard, User $user): static
    {
        $this->app['session.store']->flush();
        Auth::forgetGuards();

        return $this->actingAs($user, $guard);
    }
}
