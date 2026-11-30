<?php

namespace Tests\Feature;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\UserTimezoneService;
use App\Notifications\ShipmentEtaNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ShipmentEtaCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_overdue_unknown_eta_is_a_single_scoped_queue_item_until_corrected_or_closed(): void
    {
        $this->freezeSecond();
        $this->seed();
        Notification::fake();
        Queue::fake();
        $customer = User::whereEmail('customer@example.com')->sole();
        $operator = User::whereEmail('operator.id@fastcargo.com')->sole();
        $foreign = User::whereEmail('operator.th@fastcargo.com')->sole();
        $admin = User::whereEmail('admin@fastcargo.internal')->sole();
        $operatorToken = $operator->createToken('ETA test')->plainTextToken;
        $foreignToken = $foreign->createToken('ETA test')->plainTextToken;
        $adminToken = $admin->createToken('ETA test')->plainTextToken;

        $original = now()->addHours(2)->toImmutable();
        $target = $this->booking($customer, 'T05-ETA-BOUNDARY', ['original_eta_at' => $original]);
        $this->leg($target, 1, ['leg_type' => 'FIRST_MILE', 'scheduled_arrival_at' => now()->subDay()]);
        $this->leg($target, 2, ['expected_departure_at' => now()->subHour(), 'scheduled_arrival_at' => now()]);
        $this->leg($target, 3, ['expected_departure_at' => now()->subHour(), 'scheduled_arrival_at' => now()->subMinute()]);
        $unknown = $this->booking($customer, 'T05-ETA-UNKNOWN', ['original_eta_at' => now()->subDay()]);
        $this->leg($unknown, 1, []);
        $onTime = $this->booking($customer, 'T05-ETA-ON-TIME', [
            'original_eta_at' => $original, 'current_eta_at' => $original,
        ]);
        $this->leg($onTime, 1, ['scheduled_arrival_at' => now()->subHour()]);

        $marker = 'data-eta-check-shipment="'.$target->id.'"';
        $details = "/api/shipments/$target->id";
        $queueFilter = '/api/shipments?tracking_number='.$target->tracking_number;
        $adminUrl = 'http://admin.fastcargo.local/shipments';
        $dashboard = 'http://operator.fastcargo.local/dashboard?eta_page=1';
        $correct = "http://operator.fastcargo.local/bookings/$target->id/eta";
        $initialKpis = $this->portal($admin, 'admin')->get($adminUrl)->assertOk()->viewData('kpis');

        $this->portal($operator, 'operator')->withSession(['locale' => 'id'])
            ->get($dashboard)->assertOk()->assertSee('Perlu Cek ETA')->assertDontSee($marker, false);
        $this->api('GET', "$queueFilter&needs_eta_check=1", $operatorToken)->assertOk()->assertJsonPath('total', 0);
        $this->api('GET', "$queueFilter&needs_eta_check=0", $operatorToken)->assertOk()->assertJsonPath('total', 1);
        $this->api('GET', $details, $operatorToken)->assertOk()->assertJsonPath('data.needs_eta_check', false);

        $this->travel(1)->second();
        foreach (range(1, 2) as $refresh) {
            $html = $this->portal($operator, 'operator')->get($dashboard)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, $marker));
        }
        $this->portal($foreign, 'operator')->get($dashboard)->assertOk()->assertDontSee($marker, false);
        $this->portal($foreign, 'operator')->get($correct)->assertNotFound();
        $this->api('GET', "$queueFilter&needs_eta_check=1", $operatorToken)->assertOk()->assertJsonPath('total', 1);
        $this->api('GET', "$queueFilter&needs_eta_check=1", $foreignToken)->assertOk()->assertJsonPath('total', 0);
        $this->api('GET', "$queueFilter&needs_eta_check=0", $operatorToken)->assertOk()->assertJsonPath('total', 0);
        $this->api('GET', '/api/shipments?needs_eta_check=1&tracking_number='.$unknown->tracking_number, $operatorToken)
            ->assertOk()->assertJsonPath('total', 0);
        $this->api('GET', $details, $operatorToken)->assertOk()->assertJsonPath('data.needs_eta_check', true)
            ->assertJsonPath('data.eta_status', 'AWAITING_CONFIRMATION')->assertJsonPath('data.delayed', null);
        $this->api('GET', "$details/tracking", $operatorToken)->assertOk()->assertJsonPath('arrival.needs_eta_check', true);
        foreach ([0, 1] as $value) {
            $this->api('GET', "$queueFilter&delayed=$value", $adminToken)->assertOk()->assertJsonPath('total', 0);
        }
        $this->portal($admin, 'admin')->get($adminUrl)->assertOk()->assertViewHas('kpis', $initialKpis);
        Notification::assertNothingSent();

        $this->portal($operator, 'operator')->get($correct)->assertOk()->assertSee(__('eta_check.reason'));
        $arrival = $original->addSeconds(21601);
        $localArrival = app(UserTimezoneService::class)->format($arrival, $operator, 'Y-m-d\TH:i:s');
        $this->portal($operator, 'operator')->patchJson($correct, ['eta' => $localArrival, 'reason' => '  '])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->api('PATCH', "$details/eta", $operatorToken, ['eta' => now()->toIso8601String(), 'reason' => 'Too late'])
            ->assertUnprocessable()->assertJsonValidationErrors('eta');
        $this->api('PATCH', "$details/eta", $foreignToken, ['eta' => $arrival->toIso8601String(), 'reason' => 'Outside scope'])
            ->assertNotFound();

        $revised = ['eta' => $localArrival, 'reason' => 'Hub confirmed the transfer window'];
        $this->portal($operator, 'operator')->patch($correct, $revised)
            ->assertRedirectToRoute('operator.dashboard', ['eta_page' => 1])->assertSessionHasNoErrors();
        $time = $target->refresh()->eta_revised_at;
        $this->api('GET', $details, $operatorToken)->assertOk()
            ->assertJsonPath('data.original_eta_at', $original->toJSON())
            ->assertJsonPath('data.current_eta_at', $arrival->toJSON())
            ->assertJsonPath('data.needs_eta_check', false)
            ->assertJsonPath('data.delay_seconds', 21601)
            ->assertJsonPath('data.delay_severity', 'MEDIUM')
            ->assertJsonPath('data.eta_reason', $revised['reason'])
            ->assertJsonPath('data.eta_source', 'operator')
            ->assertJsonPath('data.eta_revised_at', $time->toJSON());
        $this->api('GET', "$queueFilter&needs_eta_check=1", $operatorToken)->assertOk()->assertJsonPath('total', 0);
        $this->api('GET', "$queueFilter&delayed=1", $adminToken)->assertOk()->assertJsonPath('total', 1);
        $this->portal($operator, 'operator')->get($dashboard)->assertOk()->assertDontSee($marker, false);
        $this->portal($admin, 'admin')->get("$adminUrl?delayed=1&tracking_number={$target->tracking_number}")->assertOk()
            ->assertSee($target->tracking_number)
            ->assertViewHas('kpis', fn ($kpis) => $kpis['Delayed'] === $initialKpis['Delayed'] + 1
                && $kpis['Delay rate'] === number_format(100 * $kpis['Delayed'] / OpsCargoBooking::withComparableEta()->count(), 1).'%');

        $this->travel(1)->second();
        $this->api('PATCH', "$details/eta", $operatorToken, ['eta' => $arrival->toIso8601String(), 'reason' => $revised['reason']])
            ->assertOk()->assertJsonPath('data.eta_revised_at', $time->toJSON());
        Notification::assertSentToTimes($customer, ShipmentEtaNotification::class, 1);
        $audit = DB::table('adm_immutable_audit_trails')->where('target_id', $target->id)->where('action', 'SHIPMENT_ETA_CHANGED')->sole();
        $this->assertSame($operator->id, $audit->actor_id);
        $this->assertSame('operator', json_decode($audit->after, true)['source']);

        $this->api('PATCH', "$details/eta", $operatorToken, ['eta' => null, 'reason' => 'Waiting for the hub to confirm'])
            ->assertOk()->assertJsonPath('data.needs_eta_check', true)->assertJsonPath('data.delayed', null);
        $this->portal($operator, 'operator')->get($dashboard)->assertOk()->assertSee($marker, false);
        $this->portal($admin, 'admin')->get($adminUrl)->assertOk()->assertViewHas('kpis', $initialKpis);

        foreach (['DELIVERED', 'CANCELLED', 'FAILED'] as $closed) {
            $target->update(['cargo_status' => $closed]);
            $this->api('GET', "$queueFilter&needs_eta_check=1", $operatorToken)->assertOk()->assertJsonPath('total', 0);
            $this->portal($operator, 'operator')->get($dashboard)->assertOk()->assertDontSee($marker, false);
        }
        $this->api('PATCH', "$details/eta", $operatorToken, ['eta' => null, 'reason' => 'Closed'])
            ->assertUnprocessable();
    }

    public function test_eta_queue_uses_the_saved_first_inter_hub_schedule_and_legacy_manifest_fallback(): void
    {
        $this->freezeSecond();
        $this->seed();
        $customer = User::whereEmail('customer@example.com')->sole();
        $manifest = OpsManifest::create([
            'manifest_number' => 'T05-LEGACY-SCHEDULE', 'origin_port_id' => 'IDJKT', 'destination_port_id' => 'SGSIN',
            'transport_mode' => 'SEA', 'vessel_or_vehicle_name' => 'Synthetic ETA vessel', 'voyage_number' => 'T05',
            'departure_eta' => now()->subDay(), 'arrival_eta' => now()->addHour(), 'scheduled_eta' => now()->subSecond(),
        ]);
        $legacy = $this->booking($customer, 'T05-ETA-LEGACY');
        $this->leg($legacy, 1, ['manifest_id' => $manifest->id]);

        $saved = $this->booking($customer, 'T05-ETA-SAVED');
        $this->leg($saved, 1, [
            'manifest_id' => $manifest->id,
            'expected_departure_at' => now()->subDay(),
            'scheduled_arrival_at' => now()->addHour(),
        ]);
        $this->leg($saved, 2, ['scheduled_arrival_at' => now()->subHour()]);

        $local = $this->booking($customer, 'T05-ETA-LOCAL');
        $this->leg($local, 1, ['leg_type' => 'FIRST_MILE', 'scheduled_arrival_at' => now()->subHour()]);
        $this->leg($local, 2, ['leg_type' => 'LAST_MILE', 'scheduled_arrival_at' => now()->subHour()]);

        foreach ([[$legacy, true], [$saved, false], [$local, false]] as [$booking, $result]) {
            $this->assertSame($result, $booking->needsEtaCheck());
            $this->assertSame($result, OpsCargoBooking::whereKey($booking->id)->needsEtaCheck()->exists());
            $this->assertSame(! $result, OpsCargoBooking::whereKey($booking->id)->needsEtaCheck(false)->exists());
        }
    }

    private function booking(User $customer, string $tracking, array $attributes = []): OpsCargoBooking
    {
        return OpsCargoBooking::create($attributes + [
            'tracking_number' => $tracking, 'shipper_id' => $customer->id, 'origin_hub_id' => 'IDJKT',
            'destination_hub_id' => 'SGSIN', 'cargo_status' => 'IN_TRANSIT', 'cargo_type' => 'GENERAL_CARGO',
            'total_weight_kg' => 10, 'total_volume_cbm' => 0.1, 'declared_goods_value' => 10000,
        ]);
    }

    private function leg(OpsCargoBooking $booking, int $sequence, array $attributes): void
    {
        $booking->shipmentLegs()->create($attributes + [
            'sequence_order' => $sequence, 'leg_type' => 'INTERNATIONAL_LINEHAUL', 'transport_mode' => 'SEA',
            'from_hub_id' => 'IDJKT', 'to_hub_id' => 'SGSIN', 'status' => 'ASSIGNED',
        ]);
    }

    private function portal(User $user, string $guard): static
    {
        $this->app['session.store']->flush();
        Auth::forgetGuards();

        return $this->actingAs($user, $guard);
    }

    private function api(string $method, string $url, string $token, array $data = []): TestResponse
    {
        Auth::forgetGuards();

        return $this->json($method, $url, $data, ['Authorization' => 'Bearer '.$token]);
    }
}
