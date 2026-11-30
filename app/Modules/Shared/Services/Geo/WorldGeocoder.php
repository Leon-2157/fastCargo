<?php

namespace App\Modules\Shared\Services\Geo;

use App\Modules\Shared\Services\CountryDirectoryService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class WorldGeocoder
{
    private const ARCGIS = 'https://geocode.arcgis.com/arcgis/rest/services/World/GeocodeServer/';

    public function __construct(private CountryDirectoryService $directory) {}

    public function search(string $query, bool $settlementsOnly): array
    {
        $token = config('geo.arcgis_storage_token');
        $options = [
            'SingleLine' => $query,
            'outFields' => 'PlaceName,Place_addr,LongLabel,ShortLabel,Addr_type,City,Subregion,Region,Postal,Country',
            'maxLocations' => 12,
            'outSR' => 4326,
        ];
        if ($settlementsOnly) {
            $options['category'] = 'Populated Place';
        }
        if ($token && ! $settlementsOnly) {
            $options += ['token' => $token, 'forStorage' => 'true'];
        }
        $data = $this->request(self::ARCGIS.'findAddressCandidates', $options + ['f' => 'json', 'langCode' => 'en']);
        $items = [];
        foreach ($data['candidates'] ?? [] as $candidate) {
            $attributes = $candidate['attributes'] ?? [];
            $place = $this->arcgisPlace($attributes, $candidate['location'] ?? []);
            if ($place) {
                $items[] = $place + ['persist' => ! $settlementsOnly && (bool) $token, 'score' => $candidate['score'] ?? 0];
            }
        }

        return $items ?: $this->nominatim('search', ['q' => $query, 'limit' => 8], $settlementsOnly);
    }

    public function reverse(float $lat, float $lng): ?array
    {
        $data = $this->request(self::ARCGIS.'reverseGeocode', ['f' => 'json', 'langCode' => 'en', 'location' => "{$lng},{$lat}"]);

        return $this->arcgisPlace($data['address'] ?? [], $data['location'] ?? [])
            ?? ($this->nominatim('reverse', ['lat' => $lat, 'lon' => $lng])[0] ?? null);
    }

    private function arcgisPlace(array $address, array $point): ?array
    {
        $code = $this->directory->code($address['CountryCode'] ?? $address['Country'] ?? null);
        $title = ($address['PlaceName'] ?? '') ?: ($address['Address'] ?? $address['ShortLabel'] ?? $address['City'] ?? '') ?: ($address['ShortLabel'] ?? '');
        if (! $code || ! $title || ($address['Addr_type'] ?? '') === 'Country' || ! isset($point['x'], $point['y'])) {
            return null;
        }

        return [
            'name' => $title,
            'subtitle' => GazetteerIndex::subtitle($title, $address['District'] ?? '', $address['City'] ?? '', $address['Subregion'] ?? '', $address['Region'] ?? '', $address['Postal'] ?? ''),
            'postal_code' => $address['Postal'] ?? '',
            'country_code' => $code,
            'lat' => (float) $point['y'],
            'lng' => (float) $point['x'],
        ];
    }

    private function nominatim(string $endpoint, array $options, bool $settlementsOnly = false): array
    {
        $base = config('geo.nominatim_url');
        if (! $base || strtolower((string) parse_url($base, PHP_URL_HOST)) === 'nominatim.openstreetmap.org') {
            return [];
        }
        $data = $this->request(rtrim($base, '/').'/'.$endpoint, $options + ['format' => 'jsonv2', 'addressdetails' => 1, 'accept-language' => 'en']);
        $items = [];
        foreach ($endpoint === 'reverse' ? [$data] : $data as $place) {
            $addr = $place['address'] ?? [];
            $code = $this->directory->code($addr['country_code'] ?? null);
            $name = $place['name'] ?? '';
            $type = $place['addresstype'] ?? '';
            if (! $code || $name === '' || $type === 'country' || ! isset($place['lat'], $place['lon'])
                || ($settlementsOnly && ! in_array($type, ['city', 'town', 'village', 'municipality', 'suburb'], true))) {
                continue;
            }
            $items[] = [
                'name' => $name, 'subtitle' => GazetteerIndex::subtitle($name, $addr['city'] ?? $addr['town'] ?? '', $addr['county'] ?? '', $addr['state'] ?? '', $addr['postcode'] ?? ''),
                'country_code' => $code, 'lat' => (float) $place['lat'], 'lng' => (float) $place['lon'],
            ];
        }

        return $items;
    }

    private function request(string $url, array $options): array
    {
        try {
            $response = Http::acceptJson()->connectTimeout(1)->timeout(2)->get($url, $options);

            return $response->successful() ? (array) $response->json() : [];
        } catch (ConnectionException) {
            return [];
        }
    }
}
