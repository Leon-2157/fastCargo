<?php

namespace Tests\Feature\Api;

use App\Modules\Shared\Services\Geo\WorldGeocoder;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ArcgisGeocodingTest extends TestCase
{
    public function test_arcgis_handles_success_empty_results_and_service_failure(): void
    {
        config(['geo.nominatim_url' => null]);
        Http::preventStrayRequests();
        Http::fake(['geocode.arcgis.com/*' => Http::sequence()->push(['candidates' => [[
            'location' => ['x' => 106.85, 'y' => -6.2],
            'attributes' => ['PlaceName' => 'Jakarta', 'Country' => 'IDN', 'Addr_type' => 'Locality'],
        ]]])->push(['candidates' => []])->push([], 503)]);
        $geocoder = app(WorldGeocoder::class);
        $this->assertSame('ID', $geocoder->search('Jakarta', true)[0]['country_code']);
        $this->assertSame([], $geocoder->search('No address', true));
        $this->assertSame([], $geocoder->search('Service unavailable', true));
        Http::assertSentCount(3);
    }
}
