<?php

namespace Tests\Feature;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Services\ActiveServiceCountryService;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PublicTrackingPrivacyTest extends TestCase
{
    public function test_guest_tracking_uses_only_public_booking_reference_and_keeps_masked_polling(): void
    {
        $this->withoutVite();
        $this->withoutExceptionHandling();
        config([
            'database.default' => 'public_tracking_fixture',
            'database.connections.public_tracking_fixture' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'cache.default' => 'array',
            'services.routing.osrm_url' => '',
            'broadcasting.connections.pusher.key' => 'private-pusher-key',
            'broadcasting.connections.pusher.options.host' => 'private-pusher-host',
        ]);

        // Exercise both real routes and their serializers without using the shared test database.
        DB::statement('CREATE TABLE ops_cargo_bookings (id TEXT PRIMARY KEY, tracking_number TEXT, cargo_status TEXT, origin_hub_id TEXT, destination_hub_id TEXT, origin_lat REAL, origin_lng REAL, created_at TEXT)');
        DB::statement('CREATE TABLE ops_shipment_legs (id TEXT PRIMARY KEY, cargo_booking_id TEXT, sequence_order INTEGER, leg_type TEXT, transport_mode TEXT, status TEXT, from_hub_id TEXT, to_hub_id TEXT)');
        DB::statement('CREATE TABLE ops_tracking_events (id INTEGER PRIMARY KEY, cargo_booking_id TEXT, event_timestamp TEXT, created_at TEXT)');
        DB::statement('CREATE TABLE ports (id TEXT PRIMARY KEY, name TEXT, city TEXT, country_code TEXT, latitude REAL, longitude REAL)');
        DB::statement('CREATE TABLE system_announcements (is_active INTEGER, target_audience TEXT, starts_at TEXT, ends_at TEXT, created_at TEXT)');
        $this->mock(ActiveServiceCountryService::class)->shouldReceive('mapCountryStatesPayload')->andReturn([]);
        Cache::put('route_geom:TRUCK:-6.1250,106.7500:-6.2500,107.2500', [
            'coordinates' => [[106.75, -6.125], [107.25, -6.25]], 'provider' => 'OSRM', 'distance_km' => 57.5,
        ]);

        $uuid = '75e0f292-be6c-4d7a-98b4-a29c6c6ce6c4';
        $legId = '50414b41-26c4-448c-ada4-04ce6a710941';
        $tracking = 'FC-PUBLIC-MASKED';
        DB::table('ports')->insert([
            ['id' => 'A', 'name' => 'Origin Hub', 'city' => 'Jakarta', 'country_code' => 'ID', 'latitude' => -6.125, 'longitude' => 106.75],
            ['id' => 'B', 'name' => 'Transfer Hub', 'city' => 'Bekasi', 'country_code' => 'ID', 'latitude' => -6.25, 'longitude' => 107.25],
        ]);
        DB::table('ops_cargo_bookings')->insert([
            'id' => $uuid, 'tracking_number' => $tracking, 'cargo_status' => 'IN_TRANSIT', 'origin_hub_id' => 'A',
            'destination_hub_id' => 'B', 'origin_lat' => -6.987654, 'origin_lng' => 106.987654, 'created_at' => now(),
        ]);
        DB::table('ops_shipment_legs')->insert([
            'id' => $legId, 'cargo_booking_id' => $uuid, 'sequence_order' => 1, 'leg_type' => 'FIRST_MILE',
            'transport_mode' => 'TRUCK', 'status' => 'IN_TRANSIT', 'from_hub_id' => 'A', 'to_hub_id' => 'B',
        ]);

        $booking = OpsCargoBooking::findOrFail($uuid);
        $cache = app(LiveTelemetryCacheService::class);
        $cache->recordLegStep($booking->shipmentLegs->sole(), [
            'cargo_booking_id' => $uuid, 'leg_id' => $legId, 'leg_type' => 'FIRST_MILE', 'transport_mode' => 'TRUCK',
            'position_source' => 'device_gps', 'status' => 'IN_TRANSIT', 'is_local_delivery' => true,
            'latitude' => -6.987654, 'longitude' => 106.987654, 'masked_latitude' => -6.125, 'masked_longitude' => 106.75,
            'geometry' => [[106.987654, -6.987654], [107.25, -6.25]],
        ]);

        $path = "/track/{$tracking}";
        $page = $this->get($path)->assertOk()->assertSee($tracking)->assertSee('Origin Hub')->assertSee('shipmentMap');
        $poll = $this->getJson("{$path}/live")->assertOk()
            ->assertJsonPath('tracking_number', $tracking)
            ->assertJsonPath('cargo_status', 'IN_TRANSIT')
            ->assertJsonPath('active_leg_id', $legId)
            ->assertJsonPath('legs.0.id', $legId)
            ->assertJsonPath('live.leg_id', $legId)
            ->assertJsonPath('live.latitude', -6.125)
            ->assertJsonPath('live.longitude', 106.75)
            ->assertJsonMissingPath('cargo_booking_id')
            ->assertJsonMissingPath('live.cargo_booking_id')
            ->assertJsonMissingPath('live.geometry');

        foreach ([$page, $poll] as $response) {
            $response->assertDontSee($uuid)->assertDontSee('106.987654');
        }

        $this->assertSame(1, preg_match("/const options = JSON\\.parse\\('([^']+)'\\);/", $page->getContent(), $matches));
        $options = json_decode(json_decode('"'.$matches[1].'"', true, flags: JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        foreach (['bookingId', 'pusherKey', 'pusherHost', 'pusherPort'] as $privateOption) {
            $this->assertArrayNotHasKey($privateOption, $options);
        }
        $this->assertArrayNotHasKey('booking_id', $options['routeGeometry']);
        $this->assertSame($legId, $options['routeGeometry']['segments'][0]['leg_id']);
        $this->assertSame([106.75, -6.125], $options['routeGeometry']['segments'][0]['coordinates'][0]);
        $this->assertTrue($options['maskLocalCoords']);
        $this->assertSame("{$path}/live", $options['pollUrl']);
        $this->assertSame($poll->json(), $options['initialSnapshot']);

        $private = $cache->buildBookingSnapshot($booking);
        $this->assertSame($uuid, $private['cargo_booking_id']);
        $this->assertSame($uuid, $private['live']['cargo_booking_id']);
        $this->assertSame(106.987654, $private['live']['longitude']);
        $this->assertSame([106.987654, -6.987654], $private['live']['geometry'][0]);

        $cache->forgetBooking($uuid);
        $this->getJson("{$path}/live")->assertOk()->assertJsonPath('live', null)->assertDontSee($uuid);
        $this->withExceptionHandling()->getJson('/track/FC-NOT-FOUND/live')->assertNotFound();
    }
}
