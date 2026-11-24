<?php

namespace App\Modules\Shared\Services\Geo;

use App\Modules\Shared\Services\ActiveServiceCountryService;
use App\Modules\Shared\Services\CountryDirectoryService;
use Illuminate\Support\Str;
use PDO;

class AseanGazetteerService
{
    public function __construct(
        private CountryDirectoryService $directory,
        private ActiveServiceCountryService $countries,
        private IslandReachabilityService $islands,
        private WorldGeocoder $world,
    ) {}

    public function search(string $query, string $scope = 'customer_active', ?string $locale = null): array
    {
        $customer = $scope === 'customer_active';
        $match = $this->directory->matchCountryQuery($query);
        $code = $match['iso_a2'] ?? null;
        if ($customer && $code && ($state = $this->countries->state($code)) !== 'ACTIVE') {
            return ['blocked' => $this->blocked($code, $state, $locale), 'items' => []];
        }

        $db = $this->db();
        $codes = $code ? [$code] : ($customer ? $this->countries->activeCodes() : []);
        $rows = $db ? $this->lookup($db, $query, $codes, $code !== null) : [];
        if (! $customer && $code) {
            array_unshift($rows, ['name' => $this->directory->countryName($code, $locale), 'subtitle' => '', 'country_code' => $code, 'lat' => null, 'lng' => null]);
        }
        $street = preg_match('/\b(?:jl|jalan|road|rd|street|tower|avenue|soi)\b|\d/u', Str::lower($query));
        if (count($rows) < 3 && (! $customer || ! $rows || $street)) {
            $online = $this->world->search($query, ! $customer);
            $write = $db ? GazetteerIndex::writer($db) : null;
            $blocked = null;
            $fenced = $customer ? $this->countries->activeCodes() : [];
            foreach ($online as $row) {
                $cc = $row['country_code'];
                if ($customer && ! in_array($cc, $fenced, true)) {
                    if (($row['score'] ?? 0) >= 90) {
                        $blocked ??= $this->blocked($cc, $this->countries->state($cc), $locale);
                    }

                    continue;
                }
                if ($code && $cc !== $code) {
                    continue;
                }
                if ($write && ($row['persist'] ?? false)) {
                    $write($row['name'], $row['subtitle'], $cc, $this->directory->countryName($cc, 'en'), $row['postal_code'], 75, 0, $row['lat'], $row['lng']);
                }
                $rows[] = $row;
            }
            if (! $rows && $blocked) {
                return ['blocked' => $blocked, 'items' => []];
            }
        }

        return ['blocked' => null, 'items' => $this->items($rows, $locale)];
    }

    public function reverse(float $lat, float $lng, string $scope = 'customer_active', ?string $locale = null): array
    {
        $code = $this->islands->locateCountry($lat, $lng);
        if ($code === null) {
            return ['allowed' => false, 'reason' => 'OCEAN', 'message' => str_starts_with($locale ?? app()->getLocale(), 'id')
                ? 'Titik berada di perairan laut lepas. Pilih lokasi daratan di wilayah layanan aktif.'
                : 'This point is offshore. Choose a location on land.'];
        }
        if ($scope === 'customer_active' && ($state = $this->countries->state($code)) !== 'ACTIVE') {
            return ['allowed' => false, 'reason' => $state] + $this->blocked($code, $state, $locale);
        }

        $row = $this->world->reverse($lat, $lng);
        if (($row['country_code'] ?? null) !== $code || ! preg_match('/\p{Latin}/u', $row['name'])) {
            $row = $this->nearest($lat, $lng, $code);
        }
        $row ??= ['name' => sprintf('%.5f, %.5f', $lat, $lng), 'subtitle' => '', 'country_code' => $code];

        return ['allowed' => true] + $this->item(array_replace($row, ['lat' => $lat, 'lng' => $lng]), $locale);
    }

    private function blocked(string $code, string $state, ?string $locale): array
    {
        $name = $this->directory->countryName($code, $locale);
        $indonesian = str_starts_with($locale ?? app()->getLocale(), 'id');
        $message = match ([$state, $indonesian]) {
            ['SUSPENDED', true] => "Layanan pengiriman ke {$name} sedang ditangguhkan sementara.",
            ['SUSPENDED', false] => "Shipping to {$name} is temporarily suspended.",
            ['LOCKED', false] => "Shipping to {$name} is not yet available.",
            default => "Layanan pengiriman ke {$name} belum tersedia.",
        };

        return ['state' => $state, 'country_code' => $code, 'country_name' => $name, 'message' => $message];
    }

    private function db(): ?PDO
    {
        $path = GazetteerIndex::path();

        return is_file($path) ? GazetteerIndex::open($path) : null;
    }

    private function lookup(PDO $db, string $query, array $codes, bool $countryOnly): array
    {
        $params = $codes;
        $where = $codes ? 'places.country_code IN ('.implode(',', array_fill(0, count($codes), '?')).')' : '1=1';
        if ($countryOnly) {
            $sql = "SELECT * FROM places WHERE {$where} ORDER BY feature_rank DESC, population DESC LIMIT 16";
        } else {
            preg_match_all('/[\p{L}\p{N}]+/u', $query, $tokens);
            if (! $tokens[0]) {
                return [];
            }
            $phrase = implode(' ', array_map(fn ($token) => '"'.$token.'"*', array_slice($tokens[0], 0, 12)));
            $sql = "SELECT places.* FROM places_fts JOIN places ON places.id=places_fts.rowid
                WHERE places_fts MATCH ? AND {$where}
                ORDER BY places.feature_rank * 10 + min(25, log10(places.population + 1) * 5) - bm25(places_fts, 9, 2, 0.2, 2) DESC
                LIMIT 32";
            array_unshift($params, $phrase);
        }
        $stmt = $db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    private function nearest(float $lat, float $lng, string $code): ?array
    {
        $db = $this->db();
        if (! $db) {
            return null;
        }
        $stmt = $db->prepare('SELECT * FROM places WHERE country_code=:code
            AND lat BETWEEN :south AND :north AND lng BETWEEN :west AND :east
            ORDER BY (lat-:lat)*(lat-:lat) + (lng-:lng)*(lng-:lng)*:scale LIMIT 1');
        $scale = max(0.1, cos(deg2rad($lat)));
        foreach ([0.02, 0.15, 0.5] as $radius) {
            $stmt->execute(['code' => $code, 'lat' => $lat, 'lng' => $lng, 'scale' => $scale ** 2,
                'south' => $lat - $radius, 'north' => $lat + $radius, 'west' => $lng - $radius / $scale, 'east' => $lng + $radius / $scale]);
            if ($row = $stmt->fetch()) {
                return $row;
            }
        }

        return null;
    }

    private function items(array $rows, ?string $locale): array
    {
        $items = [];
        $seen = [];
        foreach ($rows as $row) {
            $item = $this->item($row, $locale);
            $key = $item['country_code'].'|'.GazetteerIndex::normalize($item['title']);
            $labelKey = $key.'|'.GazetteerIndex::normalize($item['subtitle']);
            if (isset($seen[$labelKey])) {
                continue;
            }
            foreach ($items as $other) {
                if ($other['country_code'] === $item['country_code'] && GazetteerIndex::normalize($other['title']) === GazetteerIndex::normalize($item['title'])
                    && $item['lat'] !== null && $other['lat'] !== null
                    && hypot($other['lat'] - $item['lat'], ($other['lng'] - $item['lng']) * cos(deg2rad($item['lat']))) < 0.0009) {
                    continue 2;
                }
            }
            $seen[$labelKey] = true;
            $items[] = $item;
            if (count($items) === 8) {
                break;
            }
        }

        return $items;
    }

    private function item(array $row, ?string $locale): array
    {
        $code = $row['country_code'];
        $name = $this->directory->countryName($code, $locale);
        $title = Str::ascii($row['name']) ?: $row['name'];
        $subtitle = Str::ascii($row['subtitle']) ?: $row['subtitle'];

        return [
            'title' => $title,
            'subtitle' => $subtitle,
            'label' => GazetteerIndex::subtitle('', $title, $subtitle, $name),
            'country_code' => $code,
            'country_name' => $name,
            'lat' => isset($row['lat']) ? (float) $row['lat'] : null,
            'lng' => isset($row['lng']) ? (float) $row['lng'] : null,
        ];
    }
}
