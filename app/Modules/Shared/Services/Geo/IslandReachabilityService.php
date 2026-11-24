<?php

namespace App\Modules\Shared\Services\Geo;

class IslandReachabilityService
{
    private static array $boundaries;

    private function boundaries(): array
    {
        if (! isset(self::$boundaries)) {
            $world = json_decode(file_get_contents(public_path('data/world-countries.geojson')), true, flags: JSON_THROW_ON_ERROR);
            $regions = json_decode(file_get_contents(resource_path('data/asean-boundaries.json')), true, flags: JSON_THROW_ON_ERROR);
            foreach ($world['features'] as $feature) {
                $code = $feature['properties']['iso_a2'];
                $regions[$code] ??= $feature['geometry']['coordinates'];
            }
            foreach ($regions as $code => $polygons) {
                foreach ($polygons as $polygon) {
                    $xs = array_column($polygon[0], 0);
                    $ys = array_column($polygon[0], 1);
                    self::$boundaries[$code][] = [min($xs), min($ys), max($xs), max($ys), $polygon];
                }
            }
        }

        return self::$boundaries;
    }

    public function locateCountry(float $lat, float $lng): ?string
    {
        if (! is_finite($lat) || ! is_finite($lng) || abs($lat) > 90 || abs($lng) > 180) {
            return null;
        }

        foreach ($this->boundaries() as $code => $polygons) {
            if ($this->containingPolygon($polygons, $lat, $lng) !== null) {
                return $code;
            }
        }

        return null;
    }

    private function containingPolygon(array $polygons, float $lat, float $lng): ?array
    {
        foreach ($polygons as $polygon) {
            [$west, $south, $east, $north, $rings] = $polygon;
            if ($lng < $west || $lng > $east || $lat < $south || $lat > $north || ! $this->insideRing($lat, $lng, $rings[0])) {
                continue;
            }
            foreach (array_slice($rings, 1) as $hole) {
                if ($this->insideRing($lat, $lng, $hole)) {
                    continue 2;
                }
            }

            return $polygon;
        }

        return null;
    }

    private function insideRing(float $lat, float $lng, array $ring): bool
    {
        $inside = false;
        for ($i = 1, $count = count($ring); $i < $count; $i++) {
            [$x1, $y1] = $ring[$i - 1];
            [$x2, $y2] = $ring[$i];
            if (($y1 > $lat) !== ($y2 > $lat) && $lng < ($x2 - $x1) * ($lat - $y1) / ($y2 - $y1) + $x1) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    public function resolveLandmassGroup(string $countryCode, float $lat, float $lng): string
    {
        $countryCode = strtoupper($countryCode);
        // Classify the entire polygon using its midpoint so coastal limits cannot split an island.
        if (in_array($countryCode, ['ID', 'MY', 'PH', 'JP'], true)
            && ($polygon = $this->containingPolygon($this->boundaries()[$countryCode] ?? [], $lat, $lng))) {
            [$west, $south, $east, $north] = $polygon;
            $lat = ($south + $north) / 2;
            $lng = ($west + $east) / 2;
        }
        $group = match ($countryCode) {
            'ID' => $this->indonesianIsland($lat, $lng),
            'MY' => $lng < 107 ? 'PENINSULAR' : 'BORNEO',
            'PH' => $lat >= 12.45 ? 'LUZON' : ($lat < 9.77 && $lng >= 121.8 ? 'MINDANAO' : 'VISAYAS'),
            'JP' => match (true) {
                $lat >= 41.4 && $lng >= 139.4 => 'HOKKAIDO',
                $lat < 31.1 && $lng < 131 => 'RYUKYU',
                $lat < 34 && $lng < 131.3 => 'KYUSHU',
                $lat < 34.46 && $lng >= 131.9 && $lng < 135 => 'SHIKOKU',
                default => 'HONSHU',
            },
            default => 'MAIN',
        };

        return $countryCode.'_'.$group;
    }

    private function indonesianIsland(float $lat, float $lng): string
    {
        return match (true) {
            $lng > 102.8 && $lng < 108.5 && $lat >= -0.95 && $lat < 3.0 => 'KEPRI_BATAM',
            $lng < 104.6 && $lat > -6.1 => 'SUMATRA',
            $lat >= -0.95 && $lng < 108.5 => 'KEPRI_BATAM',
            $lat > -3.4 && $lng < 108.6 && $lng >= 105 => 'BANGKA_BELITUNG',
            $lng < 106 && $lat > -6.0 => 'SUMATRA',
            $lng < 114.64 && $lat < -5.3 => 'JAVA',
            $lng < 116 && $lat < -7.5 => 'BALI',
            $lng < 119.32 && $lat < -7.5 => 'LOMBOK_SUMBAWA',
            $lng < 125.3 && $lat < -7.5 => 'NTT',
            $lng < 118 && $lat >= -4.6 => 'KALIMANTAN',
            $lng < 125.7 && $lat >= -7.5 => 'SULAWESI',
            $lng < 130.7 => 'MALUKU',
            default => 'PAPUA',
        };
    }
}
