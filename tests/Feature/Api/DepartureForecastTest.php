<?php

namespace Tests\Feature\Api;

use App\Modules\Operator\Services\DepartureForecast;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\Port;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DepartureForecastTest extends TestCase
{
    public function test_only_forecast_near_origin_departure_is_used_and_cached(): void
    {
        $this->freezeSecond();
        config(['services.openweather.key' => 'test']);
        Http::preventStrayRequests();
        $departure = now()->addDay();
        $manifest = new OpsManifest(['status' => 'PREPARING', 'scheduled_etd' => $departure]);
        $manifest->setRelation('originPort', new Port(['latitude' => -6.2, 'longitude' => 106.8]));
        Http::fake(['api.openweathermap.org/*' => Http::response(['list' => [
            ['dt' => $departure->timestamp, 'weather' => [['description' => 'heavy rain', 'main' => 'Rain']], 'wind' => ['speed' => 9], 'pop' => 0.82],
            ['dt' => $departure->copy()->addHours(3)->timestamp, 'weather' => [['description' => 'clear sky', 'main' => 'Clear']]],
        ]])]);
        $service = new DepartureForecast;
        $this->assertSame('heavy rain', $service->forManifest($manifest)['condition']);
        $this->assertEquals(82, $service->forManifest($manifest)['rain_probability']);
        $first = $service->forManifest($manifest);
        $this->assertSame('OpenWeather', $first['source']);
        $this->assertSame('precipitation', $first['category']);
        $this->assertSame(now()->toIso8601String(), $first['fetched_at']);
        $this->assertTrue($first['time']->eq($departure));

        $later = clone $manifest;
        $later->scheduled_etd = $departure->copy()->addHours(3);
        $this->assertSame('clear sky', $service->forManifest($later)['condition']);
        $this->assertSame($first['fetched_at'], $service->forManifest($later)['fetched_at']);
        $later->scheduled_etd = now()->addDays(6);
        $this->assertSame('outside_window', $service->forManifest($later)['reason']);
        $later->scheduled_etd = $departure;
        $later->setRelation('originPort', new Port);
        $this->assertSame('no_coordinates', $service->forManifest($later)['reason']);
        $manifest->status = 'SAILING';
        $this->assertNull($service->forManifest($manifest));
        Http::assertSentCount(1);
    }

    public function test_missing_key_and_service_failure_leave_forecast_unavailable(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.openweathermap.org/*' => Http::response([], 503)]);
        $manifest = new OpsManifest(['status' => 'OPEN', 'departure_eta' => now()->addDay()]);
        $manifest->setRelation('originPort', new Port(['latitude' => 1, 'longitude' => 100]));
        config(['services.openweather.key' => null]);
        $service = new DepartureForecast;
        $this->assertFalse($service->forManifest($manifest)['available']);
        Http::assertNothingSent();
        config(['services.openweather.key' => 'test']);
        $this->assertSame('provider_failed', $service->forManifest($manifest)['reason']);
        Http::assertSentCount(1);
    }

    public function test_timeout_and_empty_forecast_have_distinct_fallbacks(): void
    {
        config(['services.openweather.key' => 'test']);
        Http::preventStrayRequests();
        Http::fakeSequence('api.openweathermap.org/*')->pushFailedConnection()->push(['list' => []]);
        $manifest = new OpsManifest(['status' => 'PREPARING', 'departure_eta' => now()->addDay()]);
        $manifest->setRelation('originPort', new Port(['latitude' => 0, 'longitude' => 0]));
        $service = new DepartureForecast;
        $this->assertSame('provider_failed', $service->forManifest($manifest)['reason']);

        $manifest->setRelation('originPort', new Port(['latitude' => 1, 'longitude' => 1]));
        $this->assertSame('no_slot', $service->forManifest($manifest)['reason']);
    }
}
