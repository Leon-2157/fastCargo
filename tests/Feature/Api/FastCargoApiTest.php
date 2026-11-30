<?php

namespace Tests\Feature\Api;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\PayG\PaymentWebhookMatcher;
use App\Modules\Shared\Services\ShipmentEta;
use App\Notifications\ShipmentEtaNotification;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class FastCargoApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Notification::fake();
        Queue::fake();
        config(['app.operator_ip_whitelist_enabled' => false]);
    }

    private function api(string $method, string $path, ?string $token = null, array $data = []): TestResponse
    {
        Auth::forgetGuards();

        return $this->json($method, '/api/'.$path, $data, $token ? ['Authorization' => 'Bearer '.$token] : []);
    }

    private function login(string $portal, string $login): string
    {
        return $this->api('POST', 'login', data: ['portal' => $portal, 'login' => $login, 'password' => 'password'])
            ->assertOk()->json('data.token');
    }

    private function cargo(string $owner): array
    {
        return ['shipper_id' => $owner, 'origin_hub' => 'IDJKT', 'destination_hub' => 'SGSIN', 'hs_code' => '6109.10',
            'commodity' => 'Cotton shirts', 'cargo_type' => 'GENERAL_CARGO', 'service_tier' => 'REGULAR',
            'weight_kg' => 20, 'volume_cbm' => 0.5, 'declared_value_idr' => 100000];
    }

    public function test_registration_portal_rules_and_revoking_one_bearer(): void
    {
        $form = ['name' => 'Synthetic customer', 'email' => 'api-register@example.test', 'phone' => '0000000000',
            'password' => 'password', 'password_confirmation' => 'password', 'privacy_consent' => true, 'user_type' => 'ADMIN_USER'];
        $this->postJson('/api/register', [])->assertUnprocessable()->assertJsonValidationErrors(['email', 'privacy_consent']);
        $this->postJson('/api/register', $form)->assertCreated()->assertJsonPath('data.user_type', 'RETAIL_CUSTOMER')->assertJsonMissingPath('data.password');
        $user = User::whereEmail($form['email'])->sole();
        Notification::assertSentTo($user, VerifyEmail::class);
        $credentials = ['portal' => 'customer', 'login' => $form['email'], 'password' => 'password'];
        $this->api('POST', 'login', data: $credentials)->assertForbidden();
        $this->api('POST', 'login', data: ['password' => 'wrong'] + $credentials)->assertUnauthorized();
        $this->api('POST', 'login', data: ['portal' => 'admin'] + $credentials)->assertUnauthorized();
        $user->markEmailAsVerified();
        $one = $this->login('customer', $user->email);
        $two = $this->login('customer', $user->email);
        $this->api('GET', 'user', $one)->assertOk()->assertJsonPath('data.id', $user->id);
        $this->api('POST', 'logout', $one)->assertOk();
        $this->api('GET', 'user', $one)->assertUnauthorized();
        $this->api('GET', 'user', $two)->assertOk();
        $user->update(['status' => 'SUSPENDED']);
        $this->api('GET', 'shipments', $two)->assertForbidden();
        Auth::forgetGuards();
        $this->get('/api/shipments')->assertUnauthorized()->assertJsonMissingPath('trace');
    }

    public function test_operator_vpn_is_enforced_at_issue_and_use(): void
    {
        $op = $this->login('operator', 'operator.id@fastcargo.com');
        config(['app.operator_ip_whitelist_enabled' => true]);
        $this->app['env'] = 'testing';
        Cache::put('operator_vpn_whitelist', ['192.0.2.0/24']);
        $this->api('GET', 'user', $op)->assertForbidden();
        $this->api('POST', 'login', data: ['portal' => 'operator', 'login' => 'operator.id@fastcargo.com', 'password' => 'password'])->assertForbidden();
    }

    public function test_operator_booking_payment_tracking_exception_and_private_portal_timeline(): void
    {
        $customer = User::whereEmail('customer@example.com')->sole();
        $other = User::factory()->create(['user_type' => 'RETAIL_CUSTOMER', 'status' => 'ACTIVE']);
        $owner = $this->login('customer', $customer->email);
        $outsider = $this->login('customer', $other->email);
        $op = $this->login('operator', 'operator.id@fastcargo.com');
        $foreign = $this->login('operator', 'operator.th@fastcargo.com');
        $admin = $this->login('admin', 'admin');
        $cargo = $this->cargo($customer->id) + ['pickup_instructions' => 'Use the east gate'];
        $this->api('POST', 'shipments', $foreign, $cargo)->assertForbidden();
        $this->api('POST', 'shipments', $owner, $cargo)->assertForbidden();
        $this->api('POST', 'shipments', $op, ['origin_hub' => 'NOWHERE'] + $cargo)->assertUnprocessable();
        $id = $this->api('POST', 'shipments', $op, $cargo)->assertCreated()->json('data.id');
        $path = "shipments/$id";
        $booking = OpsCargoBooking::findOrFail($id);
        $this->assertSame('Use the east gate', $booking->pickup_instructions);
        $this->assertSame($customer->id, $booking->shipper_id);
        $this->assertSame($customer->id, $booking->invoice->user_id);
        $this->assertSame(1, $booking->items()->count());
        $this->assertDatabaseHas('adm_immutable_audit_trails', ['action' => 'SHIPMENT_CREATED', 'target_id' => $id,
            'actor_id' => User::whereEmail('operator.id@fastcargo.com')->value('id')]);
        $this->actingAs($customer, 'customer')->get("http://customer.fastcargo.local/bookings/$id")->assertOk()->assertSee($booking->tracking_number)->assertSee('Use the east gate');
        $this->api('GET', $path, $owner)->assertOk()->assertJsonPath('data.id', $id)
            ->assertJsonStructure(['data' => ['expected_departure_at', 'actual_departure_at', 'original_expected_departure_at', 'departure_schedule_source']])
            ->assertJsonPath('data.expected_departure_at', null)->assertJsonPath('data.actual_departure_at', null)
            ->assertJsonPath('data.actual_pickup_at', null)->assertJsonPath('data.ready_for_pickup_at', null)
            ->assertJsonPath('data.actual_arrival_at', null)->assertJsonPath('data.carrier_name', null);
        foreach ([$outsider, $foreign] as $token) {
            foreach ([$path, "$path/tracking", "$path/exceptions"] as $url) {
                $this->api('GET', $url, $token)->assertNotFound()->assertJsonMissingPath('trace');
            }
            $this->api('GET', 'shipments?tracking_number='.$booking->tracking_number, $token)->assertJsonCount(0, 'data');
        }

        $event = ['event_name' => 'Cotton shipment inspected at origin', 'latitude' => -6.1, 'longitude' => 106.9];
        $this->api('POST', "$path/tracking", $op, $event)->assertUnprocessable();
        $invoice = $booking->invoice;
        $tx = PaymentTransaction::create(['invoice_id' => $invoice->id, 'payer_user_id' => $customer->id,
            'payment_gateway' => 'DIRECT_QRIS', 'payment_channel' => 'QRIS', 'transaction_ref' => 'QRIS-API-DEMO',
            'amount' => $invoice->total_invoice_amount, 'payment_status' => 'PENDING']);
        $this->assertTrue(app(PaymentWebhookMatcher::class)->processSettlement($tx->transaction_ref)['success']);
        $this->api('DELETE', $path, $owner)->assertUnprocessable();
        $this->api('POST', "$path/tracking", $op, $event + ['current_status' => 'DELIVERED'])->assertUnprocessable();
        $this->api('POST', "$path/tracking", $foreign, $event)->assertNotFound();
        $this->api('POST', "$path/tracking", $op, $event)->assertCreated();
        $this->api('GET', "$path/tracking", $owner)->assertOk()->assertJsonFragment(['event_name' => __('tracking.manual_milestone')]);
        $this->actingAs($customer, 'customer')->get("http://customer.fastcargo.local/tracking/$id")->assertOk()->assertSee(__('tracking.manual_milestone'))->assertDontSee($event['event_name'])->assertSee('data-arrival-estimate', false)->assertSee('Latest recorded location');
        $this->actingAs($customer, 'customer')->withSession(['locale' => 'id'])
            ->get("http://customer.fastcargo.local/tracking/$id")->assertOk()->assertSee('Jadwal belum tersedia');
        $this->api('POST', "$path/exceptions", $op, ['incident_type' => 'WEATHER_DELAY', 'description' => 'Wind warning without a schedule change',
            'severity' => 'LOW'])->assertCreated()->assertJsonPath('data.severity', 'LOW')->assertJsonPath('data.handling_status', 'OPEN');
        $this->assertSame('BOOKED', $booking->fresh()->cargo_status);
        $incident = ['incident_type' => 'WEATHER_HOLD', 'description' => 'Synthetic weather interruption'];
        $this->api('POST', "$path/exceptions", $foreign, $incident)->assertNotFound();
        $ticket = $this->api('POST', "$path/exceptions", $op, $incident)->assertCreated()->json('data.id');
        $this->assertSame('WEATHER_HOLD', $booking->fresh()->cargo_status);
        $this->api('GET', "$path/exceptions", $owner)->assertJsonCount(0, 'data');
        $this->api('GET', "$path/exceptions", $op)->assertJsonFragment(['id' => $ticket]);
        $decision = ['approval_status' => 'REJECTED'];
        $this->api('PATCH', "exceptions/$ticket", $op, $decision)->assertForbidden();
        $this->api('PATCH', "exceptions/$ticket", $foreign, ['handling_status' => 'INVESTIGATING'])->assertNotFound();
        $this->api('PATCH', "exceptions/$ticket", $op, ['handling_status' => 'RESOLVED'])->assertUnprocessable();
        $this->api('PATCH', "exceptions/$ticket", $op, ['handling_status' => 'INVESTIGATING'])->assertJsonPath('data.handling_status', 'INVESTIGATING');
        $this->api('PATCH', "exceptions/$ticket", $op, ['handling_status' => 'RESOLVED'])->assertJsonPath('data.handling_status', 'RESOLVED')->assertJsonPath('data.approval_status', 'PENDING_REVIEW');
        $this->assertNotNull(OpsIncidentEscalation::findOrFail($ticket)->resolved_at);
        $this->api('PATCH', "exceptions/$ticket", $admin, ['approval_status' => 'APPROVED_REFUND'])->assertUnprocessable();
        $this->api('PATCH', "exceptions/$ticket", $admin, $decision)->assertOk()->assertJsonPath('data.approval_status', 'REJECTED');
        $this->api('PATCH', "exceptions/$ticket", $admin, $decision)->assertUnprocessable();
        $this->assertNotSame('WEATHER_HOLD', $booking->fresh()->cargo_status);
    }

    public function test_pickup_uses_the_same_cycles_and_authority_in_portal_and_api(): void
    {
        $customer = User::whereEmail('customer@example.com')->sole();
        $other = User::factory()->create(['user_type' => 'RETAIL_CUSTOMER', 'status' => 'ACTIVE']);
        $operator = User::whereEmail('operator.id@fastcargo.com')->sole();
        $owner = $this->login('customer', $customer->email);
        $outsider = $this->login('customer', $other->email);
        $op = $this->login('operator', $operator->email);
        $destination = $this->login('operator', 'operator.sg@fastcargo.com');
        $foreign = $this->login('operator', 'operator.th@fastcargo.com');
        $admin = $this->login('admin', 'admin');
        $id = $this->api('POST', 'shipments', $op, $this->cargo($customer->id))->assertCreated()->json('data.id');
        $booking = OpsCargoBooking::findOrFail($id);
        $booking->invoice->update(['payment_status' => AdmInvoice::STATUS_PAID_SETTLED]);
        $path = "shipments/$id";
        $ready = ['pickup_cycle' => 0];
        $accept = ['pickup_cycle' => 1, 'outcome' => 'accepted'];
        $this->api('POST', "$path/ready-for-pickup", data: $ready)->assertUnauthorized();
        $this->api('POST', "$path/ready-for-pickup", $outsider, $ready)->assertNotFound();
        $this->api('POST', "$path/ready-for-pickup", $op, $ready)->assertForbidden();
        $this->api('POST', "$path/ready-for-pickup", $admin, $ready)->assertForbidden();
        $this->api('POST', "$path/pickup", $owner, $accept)->assertForbidden();
        $this->api('POST', "$path/pickup", $foreign, $accept)->assertNotFound();
        $this->api('POST', "$path/pickup", $destination, $accept)->assertForbidden();
        $this->api('POST', "$path/pickup", $admin, $accept)->assertForbidden();
        $this->api('POST', "$path/tracking", $op, ['event_name' => 'Received', 'current_status' => 'PICKED_UP'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_status');
        $this->api('POST', "$path/tracking", $op, ['event_name' => 'Received', 'event_type' => 'pickup_accepted'])
            ->assertUnprocessable()->assertJsonValidationErrors('event_type');

        $this->app['session.store']->flush();
        $customerUrl = "http://customer.fastcargo.local/bookings/$id";
        $operatorUrl = "http://operator.fastcargo.local/bookings/$id";
        $this->actingAs($customer, 'customer')->post("$customerUrl/ready-for-pickup", $ready)->assertRedirect()->assertSessionHasNoErrors();
        $initial = $this->api('POST', "$path/ready-for-pickup", $owner, $ready)->assertOk()->assertJsonPath('data.pickup_cycle', 1)
            ->assertJsonPath('data.pickup_status', 'READY_FOR_PICKUP')->assertJsonPath('data.cargo_status', 'BOOKED')
            ->assertJsonPath('data.actual_pickup_at', null)->json('data.ready_for_pickup_at');
        $this->assertNotNull($initial);
        $this->api('POST', "$path/pickup", $op, ['pickup_cycle' => 1, 'outcome' => 'rejected'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $reason = 'Secure the outer crate.';
        $reject = ['pickup_cycle' => 1, 'outcome' => 'rejected', 'reason' => $reason];
        $this->api('POST', "$path/pickup", $op, $reject)->assertOk()->assertJsonPath('data.pickup_status', 'IN_PREPARATION')
            ->assertJsonPath('data.ready_for_pickup_at', null)->assertJsonPath('data.packing_rejection_reason', $reason);
        $this->api('GET', $path, $owner)->assertOk()->assertJsonPath('data.packing_rejection_reason', $reason);
        $this->api('GET', $path, $destination)->assertOk()->assertJsonMissingPath('data.packing_rejection_reason');
        $this->api('GET', "$path/tracking", $owner)->assertOk()->assertDontSee($reason)->assertJsonMissingPath('data.0.actor_user_id');
        $this->actingAs($customer, 'customer')->get($customerUrl)->assertOk()->assertSee($reason)->assertSee(__('pickup.booked'));
        $this->api('POST', "$path/ready-for-pickup", $owner, $ready)->assertUnprocessable()->assertJsonValidationErrors('pickup_cycle');
        $this->api('POST', "$path/ready-for-pickup", $owner, ['pickup_cycle' => 1])->assertOk()->assertJsonPath('data.pickup_cycle', 2);
        $this->api('POST', "$path/pickup", $op, $reject)->assertUnprocessable()->assertJsonValidationErrors('pickup_cycle');
        $this->api('POST', "$path/pickup", $op, $accept)->assertUnprocessable()->assertJsonValidationErrors('pickup_cycle');

        $this->app['session.store']->flush();
        Auth::forgetGuards();
        $accept['pickup_cycle'] = 2;
        $this->actingAs($operator, 'operator')->get($operatorUrl)->assertOk()->assertSee(__('pickup.accept'));
        $this->actingAs($operator, 'operator')->post("$operatorUrl/pickup", $accept)->assertRedirect()->assertSessionHasNoErrors();
        $confirmed = $this->api('POST', "$path/pickup", $op, $accept)->assertOk()
            ->assertJsonPath('data.cargo_status', 'PICKED_UP')->assertJsonPath('data.pickup_status', 'PICKED_UP')
            ->assertJsonPath('data.pickup_dispatched_at', null)->json('data.actual_pickup_at');
        $this->assertNotNull($confirmed);
        $this->api('GET', "shipments?status=PICKED_UP&tracking_number={$booking->tracking_number}", $admin)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
        $this->api('GET', "$path/tracking", $admin)->assertOk()->assertJsonPath('pickup.actual_pickup_at', $confirmed);
        $this->assertSame(1, $booking->trackingEvents()->where('event_type', 'pickup_accepted')->count());
        $this->assertSame(1, $booking->trackingEvents()->where('event_type', 'packing_rejected')->count());
        $this->assertSame(2, $booking->trackingEvents()->where('event_type', 'pickup_ready')->count());
        Notification::assertNothingSent();
    }

    public function test_shipment_schedule_is_confirmed_by_booking_and_bulk_allocation(): void
    {
        $this->freezeSecond();
        $customer = User::whereEmail('customer@example.com')->sole();
        $operator = User::whereEmail('operator.id@fastcargo.com')->sole();
        $owner = $this->login('customer', $customer->email);
        $op = $this->login('operator', $operator->email);
        $expected = now()->addDays(2);

        foreach (['booking', 'bulk'] as $entryPoint) {
            $id = $this->api('POST', 'shipments', $op, $this->cargo($customer->id))->assertCreated()
                ->assertJsonPath('data.expected_departure_at', null)->json('data.id');
            $booking = OpsCargoBooking::findOrFail($id);
            $booking->invoice->update(['payment_status' => 'PAID_SETTLED']);
            $leg = $booking->shipmentLegs()->where('leg_type', 'INTERNATIONAL_LINEHAUL')->firstOrFail();
            $manifest = OpsManifest::create([
                'manifest_number' => 'MF-T01-'.strtoupper($entryPoint),
                'origin_port_id' => $leg->from_hub_id, 'destination_port_id' => $leg->to_hub_id,
                'transport_mode' => $leg->transport_mode, 'vessel_or_vehicle_name' => 'Demo vessel', 'voyage_number' => 'T01',
                'departure_eta' => $expected, 'arrival_eta' => $expected->copy()->addDay(),
            ]);
            $portal = 'http://operator.fastcargo.local';
            $this->actingAs($operator, 'operator')->withHeader('Sec-Fetch-Site', 'same-origin');
            if ($entryPoint === 'booking') {
                $this->post("$portal/bookings/$id/assign", [
                    'manifest_id' => $manifest->id, 'container_serial_number' => 'DEMO-123', 'container_type' => 'DRY_20FT',
                ])->assertRedirect()->assertSessionHas('success');
            } else {
                $this->postJson("$portal/legs/bulk-action", [
                    'action' => 'assign_manifest', 'manifest_id' => $manifest->id, 'leg_ids' => [$leg->id],
                ])->assertOk()->assertJsonPath('processed', 1);
            }

            $this->assertTrue($leg->fresh()->expected_departure_at->eq($expected));
            $this->api('GET', "shipments/$id", $owner)->assertOk()
                ->assertJsonPath('data.expected_departure_at', $expected->toJSON())
                ->assertJsonPath('data.original_expected_departure_at', $expected->toJSON())
                ->assertJsonPath('data.departure_schedule_source', 'manifest')
                ->assertJsonPath('data.actual_departure_at', null);
            $this->api('GET', "shipments/$id/tracking", $owner)->assertOk()
                ->assertJsonPath('departure.expected_departure_at', $expected->toJSON())
                ->assertJsonPath('departure.actual_departure_at', null);
        }
    }

    public function test_master_data_filters_update_and_preserving_cancelled_history(): void
    {
        $customer = User::whereEmail('customer@example.com')->sole();
        $owner = $this->login('customer', $customer->email);
        $op = $this->login('operator', 'operator.id@fastcargo.com');
        $foreign = $this->login('operator', 'operator.th@fastcargo.com');
        $admin = $this->login('admin', 'admin');
        $carrier = ['name' => 'Demo carrier', 'code' => 'DEMO'];
        $this->api('POST', 'carriers', $op, $carrier)->assertForbidden();
        $carrierId = $this->api('POST', 'carriers', $admin, $carrier)->assertCreated()->json('data.id');
        $this->api('POST', 'carriers', $admin, $carrier)->assertUnprocessable();
        $this->api('GET', 'carriers', $owner)->assertJsonFragment(['id' => $carrierId]);
        $hub = ['id' => 'APITEST', 'name' => 'Test Jakarta', 'city' => 'Jakarta', 'country_code' => 'ID',
            'hub_tier' => 'LOCAL_HUB', 'port_type' => 'LAND_HUB', 'latitude' => -6.2, 'longitude' => 106.84, 'service_radius_km' => 20];
        $this->api('POST', 'locations', $op, $hub)->assertForbidden();
        $this->api('POST', 'locations', $admin, ['country_code' => 'SG'] + $hub)->assertUnprocessable();
        $this->api('POST', 'locations', $admin, $hub)->assertCreated();
        $this->api('GET', 'locations', $owner)->assertJsonFragment(['id' => 'APITEST']);
        $id = $this->api('POST', 'shipments', $op, $this->cargo($customer->id) + ['carrier_id' => $carrierId])->assertCreated()->json('data.id');
        $path = "shipments/$id";
        $booking = OpsCargoBooking::findOrFail($id);
        $changes = ['recipient_email' => 'new@example.test'];
        $this->api('PATCH', $path, $owner, $changes)->assertForbidden();
        $this->api('PUT', $path, $foreign, $changes)->assertNotFound();
        $this->api('PATCH', $path, $op, ['cargo_status' => 'DELIVERED'] + $changes)->assertUnprocessable();
        $this->api('PUT', $path, $op, $changes)->assertOk()->assertJsonPath('data.recipient_email', $changes['recipient_email']);
        $query = http_build_query(['carrier_id' => $carrierId, 'origin' => $booking->origin_hub_id, 'destination' => $booking->destination_hub_id,
            'date_from' => today()->toDateString(), 'date_to' => today()->toDateString(), 'tracking_number' => $booking->tracking_number,
            'status' => 'BOOKED', 'per_page' => 1]);
        $list = "shipments?$query";
        $this->api('GET', $list.'&sla_breached=0', $owner)->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $id);
        $this->api('GET', $list.'&page=2', $owner)->assertJsonCount(0, 'data');
        $booking->shipmentLegs()->firstOrFail()->update(['sla_status' => 'BREACHED']);
        $this->api('GET', $list.'&sla_breached=1', $owner)->assertJsonPath('total', 1);
        $this->api('GET', $list.'&sla_breached=0', $owner)->assertJsonCount(0, 'data');
        $this->api('GET', 'shipments?per_page=101', $owner)->assertUnprocessable();
        $this->api('DELETE', $path, $owner)->assertOk();
        $this->assertSame('CANCELLED', $booking->invoice->payment_status);
        $this->assertTrue($booking->shipmentLegs()->where('status', '!=', 'CANCELLED')->doesntExist());
        $this->api('GET', "$path/tracking", $owner)->assertJsonFragment(['current_status' => 'CANCELLED']);
        $this->api('PATCH', $path, $op, $changes)->assertUnprocessable();
        $this->api('POST', "$path/tracking", $op, ['event_name' => 'After cancellation', 'latitude' => 1, 'longitude' => 2])->assertUnprocessable();
        $this->api('DELETE', $path, $owner)->assertUnprocessable();
    }

    public function test_eta_boundaries_manifest_recalculation_and_manual_history(): void
    {
        $this->freezeSecond();
        $customer = User::whereEmail('customer@example.com')->sole();
        $owner = $this->login('customer', $customer->email);
        $op = $this->login('operator', 'operator.id@fastcargo.com');
        $id = $this->api('POST', 'shipments', $op, $this->cargo($customer->id))->assertCreated()->json('data.id');
        $booking = OpsCargoBooking::findOrFail($id);
        $original = $booking->original_eta_at;
        $this->assertNotNull($original);
        foreach ([-1 => null, 0 => null, 21600 => 'LOW', 21601 => 'MEDIUM', 86400 => 'MEDIUM', 86401 => 'HIGH'] as $seconds => $severity) {
            $this->api('PATCH', "shipments/$id/eta", $op, [
                'eta' => $original->addSeconds($seconds)->toIso8601String(), 'reason' => 'Updated operations estimate',
            ])->assertOk()->assertJsonPath('data.delay_seconds', max($seconds, 0))->assertJsonPath('data.delay_severity', $severity);
        }
        $this->api('GET', 'shipments?delayed=1&tracking_number='.$booking->tracking_number, $owner)->assertJsonPath('total', 1);
        $leg = $booking->shipmentLegs()->where('leg_type', 'INTERNATIONAL_LINEHAUL')->firstOrFail();
        $last = $booking->shipmentLegs()->orderByDesc('sequence_order')->reorder('sequence_order', 'desc')->firstOrFail();
        $manifest = OpsManifest::create([
            'manifest_number' => 'MF-ETA-DEMO', 'origin_port_id' => $leg->from_hub_id, 'destination_port_id' => $leg->to_hub_id,
            'transport_mode' => $leg->transport_mode, 'vessel_or_vehicle_name' => 'Demo vessel', 'voyage_number' => 'ETA01',
            'departure_eta' => now()->addDay(), 'arrival_eta' => now()->addDays(3),
        ]);
        $leg->update(['manifest_id' => $manifest->id]);
        $this->api('GET', "shipments/$id", $owner)->assertOk()
            ->assertJsonPath('data.expected_departure_at', $manifest->departure_eta->toJSON())
            ->assertJsonPath('data.departure_schedule_source', 'legacy_manifest')
            ->assertJsonPath('data.original_expected_departure_at', null);
        $this->assertNull($leg->fresh()->expected_departure_at);
        $operator = User::whereEmail('operator.id@fastcargo.com')->sole();
        $manifestUrl = 'http://operator.fastcargo.local/manifests/'.$manifest->id;
        $beforeForecast = $booking->fresh()->current_eta_at;
        $beforeForecastNotice = Notification::sent($customer, ShipmentEtaNotification::class)->count();
        config(['services.openweather.key' => 'test']);
        Http::fake(['api.openweathermap.org/*' => Http::response(['list' => [
            ['dt' => now()->addDay()->timestamp, 'weather' => [['description' => 'heavy rain', 'main' => 'Rain']]],
            ['dt' => now()->addDays(2)->timestamp, 'weather' => [['description' => 'light rain', 'main' => 'Rain']]],
        ]])]);
        $this->actingAs($operator, 'operator')->get($manifestUrl)->assertOk()
            ->assertSee('heavy rain')->assertSee('OpenWeather')->assertSee('Forecast retrieved at');
        $this->assertTrue($beforeForecast->eq($booking->fresh()->current_eta_at));
        $this->assertSame($beforeForecastNotice, Notification::sent($customer, ShipmentEtaNotification::class)->count());

        $this->actingAs($operator, 'operator')->withHeader('Sec-Fetch-Site', 'same-origin')->put($manifestUrl, [
            'vessel_or_vehicle_name' => 'Demo vessel', 'voyage_number' => 'ETA01',
            'departure_eta' => now()->addDays(2)->toIso8601String(), 'arrival_eta' => now()->addDays(4)->toIso8601String(),
            'max_weight_kg' => 50000, 'max_volume_cbm' => 150, 'segregation_type' => 'GENERAL',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $afterEdit = $booking->fresh()->current_eta_at;
        $this->assertFalse($beforeForecast->eq($afterEdit));
        $this->actingAs($operator, 'operator')->get($manifestUrl)->assertOk()->assertSee('light rain');
        $this->assertTrue($afterEdit->eq($booking->fresh()->current_eta_at));
        Http::assertSentCount(1);
        $manifest->refresh();
        $booking->refresh();
        $this->assertTrue($booking->departureSummary()['expected_departure_at']->eq($manifest->scheduled_etd));
        $this->assertTrue($original->eq($booking->original_eta_at));
        $this->assertTrue($booking->current_eta_at->gte($manifest->arrival_eta->copy()->addSeconds($last->estimated_duration_seconds)));
        $this->assertDatabaseHas('adm_immutable_audit_trails', ['target_id' => $id, 'action' => 'SHIPMENT_ETA_CHANGED']);
        $admin = User::whereEmail('admin@fastcargo.internal')->sole();
        $this->actingAs($admin, 'admin')->get('http://admin.fastcargo.local/shipments?delayed=1&tracking_number='.$booking->tracking_number)
            ->assertOk()->assertSee('data-shipment-kpis', false)->assertSee($booking->tracking_number)
            ->assertViewHas('kpis', fn ($kpis) => $kpis['Delayed'] === OpsCargoBooking::delayed()->count() && $kpis['Delayed'] > 0);
        $notification = ShipmentEtaNotification::class;
        $before = Notification::sent($customer, $notification)->count();
        $this->assertGreaterThan(0, $before);
        $arrival = $booking->current_eta_at->toIso8601String();
        $this->api('PATCH', "shipments/$id/eta", $op, ['eta' => $arrival, 'reason' => 'Same estimate confirmed'])->assertOk();
        $this->assertSame($before, Notification::sent($customer, $notification)->count());
        $manifest->update(['arrival_eta' => now(), 'scheduled_eta' => now()]);
        app(ShipmentEta::class)->manifestChanged($manifest);
        $this->api('GET', "shipments/$id/tracking", $owner)->assertJsonPath('arrival.eta_status', 'AWAITING_CONFIRMATION')
            ->assertJsonPath('arrival.delayed', null)->assertJsonPath('arrival.original_eta_at', $original->toJSON());
        $legacy = $customer->bookings()->whereNull('original_eta_at')->where('cargo_status', 'SAILING')->firstOrFail();
        $this->api('PATCH', "shipments/$legacy->id/eta", $op, [
            'eta' => now()->addDay()->toIso8601String(), 'reason' => 'Confirmed legacy shipment ETA',
        ])->assertOk()->assertJsonPath('data.delayed', null)->assertJsonPath('data.original_eta_at', null);
    }
}
