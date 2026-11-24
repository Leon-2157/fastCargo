<?php

namespace Tests\Feature;

use App\Modules\Customer\Livewire\BookingWizard;
use App\Modules\Shared\Models\AdmOperatorInvitation;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\ActiveServiceCountryService;
use App\Modules\Shared\Services\Geo\GazetteerIndex;
use App\Modules\Shared\Services\Routing\CorridorGraphResolver;
use App\Modules\Shared\Services\RoutingEngineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class MapsGeofenceGazetteerAndTariffTest extends TestCase
{
    use RefreshDatabase;

    public function test_booking_and_graph_reject_ocean_and_inactive_service_countries(): void
    {
        $this->seed();
        $wizard = Livewire::actingAs(User::where('email', 'customer@example.com')->firstOrFail(), 'customer')->test(BookingWizard::class);

        foreach ([[39.9, 116.4, 'CN'], [55.75, 37.61, 'RU'], [-33.87, 151.21, 'AU'], [0, -40, null]] as [$lat, $lng, $code]) {
            try {
                app(CorridorGraphResolver::class)->resolveNearestHub($lat, $lng, $code);
                $this->fail('Expected the pin to be rejected.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('originPortId', $exception->errors());
            }

            $wizard->call('setOriginCoordinates', $lat, $lng, 'Pickup', $code)
                ->assertHasErrors('originPortId')
                ->assertSet('originPortId', null);
        }
    }

    public function test_operator_registration_and_approved_gateway_unlock_japan(): void
    {
        $this->seed();
        Storage::fake('local');
        Http::fake([
            'geocode.arcgis.com/*' => Http::response(['candidates' => [[
                'score' => 100,
                'location' => ['x' => 139.6503, 'y' => 35.6762],
                'attributes' => ['PlaceName' => 'Tokyo', 'Country' => 'JPN', 'Addr_type' => 'Locality'],
            ]]]),
        ]);

        $email = 'tokyo.ops@example.org';
        $service = app(ActiveServiceCountryService::class);
        $this->assertSame('LOCKED', $service->state('JP'));
        $headers = ['Sec-Fetch-Site' => 'same-origin'];
        $this->withHeaders($headers)->post('http://fastcargo.local/apply/operator', [
            'name' => 'Tokyo Operator', 'email' => $email, 'phone' => '+819012345678',
            'hub_name' => 'Tokyo Logistics Hub', 'city' => 'Tokyo, Japan',
        ])->assertRedirect();
        $invitation = AdmOperatorInvitation::where('email', $email)->firstOrFail();
        $this->assertSame('JP', $invitation->assigned_country_code);
        $this->assertSame('LOCKED', $service->state('JP'));

        $this->actingAs(User::where('email', 'admin@fastcargo.internal')->firstOrFail(), 'admin')
            ->post('http://admin.fastcargo.local/invitations/'.$invitation->id.'/approve', [
                'assigned_scope_level' => OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR, 'assigned_country_code' => 'JP',
                'initialize_gateway' => 1,
            ])->assertSessionHasNoErrors();
        $token = $invitation->fresh()->invitation_token;
        $this->assertNotEmpty($token);
        $this->assertNotContains('JP', $service->activeCodes());

        $this->post("http://operator.fastcargo.local/register/{$token}", [
            'password' => 'ExamplePass123!', 'password_confirmation' => 'ExamplePass123!',
            'nik' => 'JP-99887766', 'ktp_file' => UploadedFile::fake()->image('id.png'),
            'bank_name' => 'MUFG', 'bank_account_number' => '1122334455', 'bank_account_name' => 'Tokyo Operator',
        ])->assertRedirect(route('operator.country.dashboard'));

        $this->assertSame('ACTIVE', $service->state('JP'));
        User::where('email', $email)->firstOrFail()->update(['status' => 'SUSPENDED']);
        $this->assertSame('SUSPENDED', $service->state('JP'));
        $this->getJson('http://customer.fastcargo.local/geo/search?q=Japan')->assertJsonPath('blocked.state', 'SUSPENDED');
        foreach (ActiveServiceCountryService::ASEAN_CORE as $code) {
            $this->assertSame('ACTIVE', $service->state($code));
        }
    }

    public function test_fts5_ranks_capitals_and_returns_clean_hierarchies(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'fc-places-');
        config(['geo.gazetteer_path' => $path]);
        $db = GazetteerIndex::open($path);
        GazetteerIndex::create($db);
        $write = GazetteerIndex::writer($db);
        try {
            $write('Bangkok', 'Phra Nakhon, Bangkok Metropolis', 'TH', 'Thailand', '', 110, 5000000, 13.7563, 100.5018);
            $write('Bangkok', 'Karanggede, Boyolali', 'ID', 'Indonesia', '', 60, 100, -7.51, 110.6);
            $write('Padang', 'Sumatera Barat', 'ID', 'Indonesia', '', 95, 800000, -0.941, 100.417);
            $write('Padang', 'Sumatera Barat', 'ID', 'Indonesia', '', 95, 800000, -0.9411, 100.4171);
            $write('Takengon', 'Aceh Tengah, Aceh', 'ID', 'Indonesia', '', 85, 230000, 4.6319, 96.8472);
            $write('Banda Sakti', 'Kota Lhokseumawe, Aceh', 'ID', 'Indonesia', '', 65, 20000, 5.1816, 97.146);
            $write('Indonesia', '', 'ID', 'Indonesia', '', 100, 0, -6.1, 106.8);

            $this->getJson('http://customer.fastcargo.local/geo/search?q=Bangkok')
                ->assertJsonPath('items.0.country_name', 'Thailand')->assertJsonPath('items.0.title', 'Bangkok');
            foreach (['Padang' => 'Sumatera Barat', 'Takengon' => 'Aceh Tengah, Aceh', 'Banda Sakti' => 'Kota Lhokseumawe, Aceh'] as $query => $subtitle) {
                $this->getJson('http://customer.fastcargo.local/geo/search?q='.urlencode($query))
                    ->assertJsonCount(1, 'items')->assertJsonPath('items.0.subtitle', $subtitle)->assertJsonPath('items.0.country_name', 'Indonesia');
            }
            $this->getJson('http://fastcargo.local/geo/search?q=Indonesia')->assertJsonMissing(['title' => 'Indonesia']);
            $this->getJson('http://customer.fastcargo.local/geo/search?q=Australia')->assertJsonPath('blocked.state', 'LOCKED')->assertJsonCount(0, 'items');
            $this->getJson('http://operator.fastcargo.local/geo/reverse?lat=0&lng=-40')->assertJsonPath('reason', 'OCEAN');
        } finally {
            unset($write, $db);
            unlink($path);
        }
    }

    public function test_road_distance_scales_tariffs_and_persists_each_leg(): void
    {
        $this->seed();
        Http::fake(['*router.project-osrm.org*' => Http::response(['routes' => [[
            'distance' => 410000,
            'geometry' => ['coordinates' => [[96.8472, 4.6319], [95.33, 5.55]]],
        ]]])]);

        $routing = app(RoutingEngineService::class);
        $pin = $routing->resolveNearestHub(4.6319, 96.8472, 'ID');
        $this->assertSame('IDBTJ', $pin['hub']->id);
        $this->assertSame(410.0, $pin['distance_km']);
        $origin = $pin['hub'];
        $sg = Port::findOrFail('SGSIN');
        $local = $routing->planRoute($origin, $origin, 'REGULAR', 'GENERAL_CARGO', 10, 0, 10, 20);
        $this->assertSame(25000.0, $local['handling_fee_idr']);
        $this->assertSame(45000.0, $local['legs'][0]['leg_fee_idr']);
        $this->assertSame(30.0, $local['total_distance_km']);
        $near = $routing->planRoute($origin, $sg, 'REGULAR', 'GENERAL_CARGO', 10, 0, 150);
        $far = $routing->planRoute($origin, $sg, 'REGULAR', 'GENERAL_CARGO', 10, 0, 400);
        $this->assertGreaterThan($near['total_fee_idr'], $far['total_fee_idr']);

        $batam = $routing->planRoute(Port::findOrFail('IDBTM'), $sg, 'REGULAR', 'GENERAL_CARGO', 10, 0);
        $manila = $routing->planRoute($origin, Port::findOrFail('PHMNL'), 'REGULAR', 'GENERAL_CARGO', 10, 0);
        $this->assertLessThan($manila['transit_days'], $batam['transit_days']);

        $booking = OpsCargoBooking::where('tracking_number', 'RPN-20261106-001')->firstOrFail();
        $booking->shipmentLegs()->delete();
        $booking->update(['total_distance_km' => $local['total_distance_km']]);
        $routing->persistLegsForBooking($booking, $local['legs']);
        $this->assertSame('30.00', $booking->fresh()->total_distance_km);
        $this->assertSame(['10.00', '20.00'], $booking->shipmentLegs()->pluck('distance_km')->all());
    }

    public function test_corridor_and_fleet_pages_render_clean_copy(): void
    {
        $this->seed();
        config(['services.routing.osrm_url' => '']);
        $booking = OpsCargoBooking::where('tracking_number', 'RPN-20261106-001')->firstOrFail();
        $operator = User::where('email', 'operator@fastcargo.com')->firstOrFail();
        $countryOperator = OpsOperatorProfile::where('country_code', 'ID')->where('scope_level', 'COUNTRY_OPERATOR')->firstOrFail()->user;
        $cases = [
            [null, null, "http://fastcargo.local/track/{$booking->tracking_number}", 'shipmentMap'],
            [$booking->shipper, 'customer', "http://customer.fastcargo.local/bookings/{$booking->id}", 'shipmentMap'],
            [$booking->shipper, 'customer', 'http://customer.fastcargo.local/tracking', 'trackingMap'],
            [$operator, 'operator', "http://operator.fastcargo.local/bookings/{$booking->id}", 'operatorBookingMap'],
            [$operator, 'operator', 'http://operator.fastcargo.local/fleet', 'fleetMap'],
            [$countryOperator, 'operator', "http://operator.fastcargo.local/country/bookings/{$booking->id}", 'countryBookingMap'],
        ];
        foreach ($cases as [$user, $guard, $url, $map]) {
            if ($user) {
                $this->flushSession()->actingAs($user, $guard);
            }
            $response = $this->get($url);
            $this->assertSame(200, $response->getStatusCode(), $url.' '.$response->headers->get('Location'));
            $response->assertSee('id="'.$map.'"', false);
            foreach (['SAT-LINK', 'LIVE PASSAGE', 'Live AIS Stream', 'Telemetry Stream', '3D Satellite Globe', '3D Corridor'] as $text) {
                $response->assertDontSee($text);
            }
        }
    }
}
