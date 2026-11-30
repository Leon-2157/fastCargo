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

    private const COASTAL_TOLERANCE_KM = 5.0;

    private const COASTAL_BBOX_PAD_DEG = 0.06;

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

        return $this->locateCoastalCountry($lat, $lng);
    }

    private function locateCoastalCountry(float $lat, float $lng): ?string
    {
        $bestCode = null;
        $bestKm = self::COASTAL_TOLERANCE_KM;

        foreach ($this->boundaries() as $code => $polygons) {
            $km = $this->minDistanceToPolygonsKm($polygons, $lat, $lng, $bestKm);
            if ($km !== null && $km <= $bestKm) {
                $bestKm = $km;
                $bestCode = $code;
            }
        }

        return $bestCode;
    }

    private function minDistanceToPolygonsKm(array $polygons, float $lat, float $lng, float $limitKm): ?float
    {
        $best = null;
        $cosLat = max(0.1, cos(deg2rad($lat)));

        foreach ($polygons as $polygon) {
            [$west, $south, $east, $north, $rings] = $polygon;
            if (
                $lng < $west - self::COASTAL_BBOX_PAD_DEG
                || $lng > $east + self::COASTAL_BBOX_PAD_DEG
                || $lat < $south - self::COASTAL_BBOX_PAD_DEG
                || $lat > $north + self::COASTAL_BBOX_PAD_DEG
            ) {
                continue;
            }

            $ring = $rings[0];
            for ($i = 1, $count = count($ring); $i < $count; $i++) {
                [$x1, $y1] = $ring[$i - 1];
                [$x2, $y2] = $ring[$i];
                $km = $this->pointToSegmentKm($lat, $lng, $y1, $x1, $y2, $x2, $cosLat);
                if ($km <= $limitKm && ($best === null || $km < $best)) {
                    $best = $km;
                    $limitKm = $km;
                }
            }
        }

        return $best;
    }

    private function pointToSegmentKm(
        float $lat,
        float $lng,
        float $y1,
        float $x1,
        float $y2,
        float $x2,
        float $cosLat
    ): float {
        $px = $lng * $cosLat;
        $py = $lat;
        $ax = $x1 * $cosLat;
        $ay = $y1;
        $bx = $x2 * $cosLat;
        $by = $y2;

        $dx = $bx - $ax;
        $dy = $by - $ay;
        $lenSq = $dx * $dx + $dy * $dy;
        $t = $lenSq > 0.0 ? max(0.0, min(1.0, (($px - $ax) * $dx + ($py - $ay) * $dy) / $lenSq)) : 0.0;
        $cx = $ax + $t * $dx;
        $cy = $ay + $t * $dy;

        return hypot($px - $cx, $py - $cy) * 111.32;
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
            // Kepri/Batam islands only; keep Riau/Jambi mainland coast in Sumatra.
            $lng >= 105.5 && $lng < 108.5 && $lat >= 0.5 => 'KEPRI_BATAM',
            $lat >= 0.55 && $lng >= 103.30 && $lng < 105.5 => 'KEPRI_BATAM',
            $lat >= -0.75 && $lat < 0.55 && $lng >= 104.10 && $lng < 105.5 => 'KEPRI_BATAM',
            $lng < 104.6 && $lat > -6.1 => 'SUMATRA',
            $lat > -3.4 && $lng < 108.6 && $lng >= 105 => 'BANGKA_BELITUNG',
            $lng < 106.2 && $lat > -6.0 => 'SUMATRA',
            $lng < 114.64 && $lat < -5.3 => 'JAVA',
            $lng < 116 && $lat < -7.5 => 'BALI',
            $lng < 119.32 && $lat < -7.5 => 'LOMBOK_SUMBAWA',
            $lng < 125.3 && $lat < -7.5 => 'NTT',
            // East Kalimantan extends east to 119.01E (Mangkalihat/Derawan) north of -0.5.
            ($lat >= -0.5 && $lng < 119.4) || ($lat >= -4.6 && $lng < 118.2) => 'KALIMANTAN',
            $lng < 125.7 && $lat >= -7.5 => 'SULAWESI',
            $lng < 130.7 => 'MALUKU',
            default => 'PAPUA',
        };
    }
}
