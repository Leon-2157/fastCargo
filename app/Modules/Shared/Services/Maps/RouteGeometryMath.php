<?php

namespace App\Modules\Shared\Services\Maps;

class RouteGeometryMath
{
    /**
     * @return array{coordinates: list<array{0: float, 1: float}>, distance_km: float, provider: string}
     */
    public function buildGeodesicAirArc(float $fromLat, float $fromLng, float $toLat, float $toLng): array
    {
        $steps = 47;
        $phi1 = deg2rad($fromLat);
        $lam1 = deg2rad($fromLng);
        $phi2 = deg2rad($toLat);
        $lam2 = deg2rad($toLng);

        $d = 2 * asin(sqrt(sin(($phi2 - $phi1) / 2) ** 2 + cos($phi1) * cos($phi2) * (sin(($lam2 - $lam1) / 2) ** 2)));
        $coords = [];

        if ($d < 1e-6) {
            $coords = [[$fromLng, $fromLat], [$toLng, $toLat]];
        } else {
            for ($i = 0; $i <= $steps; $i++) {
                $f = $i / $steps;
                $a = sin((1 - $f) * $d) / sin($d);
                $b = sin($f * $d) / sin($d);
                $x = $a * cos($phi1) * cos($lam1) + $b * cos($phi2) * cos($lam2);
                $y = $a * cos($phi1) * sin($lam1) + $b * cos($phi2) * sin($lam2);
                $z = $a * sin($phi1) + $b * sin($phi2);
                $coords[] = [
                    round(rad2deg(atan2($y, $x)), 5),
                    round(rad2deg(atan2($z, sqrt($x * $x + $y * $y))), 5),
                ];
            }
        }

        return [
            'coordinates' => $coords,
            'distance_km' => BaseMapBuilder::haversineKm($fromLat, $fromLng, $toLat, $toLng),
            'provider' => 'GEODESIC_ARC',
        ];
    }

    /**
     * @return array{coordinates: list<array{0: float, 1: float}>, distance_km: float, provider: string}
     */
    public function buildMaritimeSeaLane(float $fromLat, float $fromLng, float $toLat, float $toLng): array
    {
        $graph = config('asean_sea_lanes', ['nodes' => [], 'edges' => []]);
        $nodes = $graph['nodes'] ?? [];
        $edges = $graph['edges'] ?? [];

        $startNode = $this->nearestNode($fromLat, $fromLng, $nodes);
        $endNode = $this->nearestNode($toLat, $toLng, $nodes);
        $nodePath = $startNode && $endNode ? $this->dijkstra($startNode, $endNode, $nodes, $edges) : [];

        $waypoints = [[$fromLat, $fromLng]];
        foreach ($nodePath as $nodeId) {
            if (isset($nodes[$nodeId])) {
                $waypoints[] = [$nodes[$nodeId][0], $nodes[$nodeId][1]];
            }
        }
        $waypoints[] = [$toLat, $toLng];

        $deduped = [];
        foreach ($waypoints as $pt) {
            $last = end($deduped);
            if (! $last || hypot($pt[0] - $last[0], $pt[1] - $last[1]) > 0.01) {
                $deduped[] = $pt;
            }
        }

        $coords = count($deduped) >= 2
            ? $this->catmullRomSpline($deduped, 6)
            : [[$fromLng, $fromLat], [$toLng, $toLat]];

        return [
            'coordinates' => $coords,
            'distance_km' => $this->polylineDistanceKm($coords),
            'provider' => 'MARITIME_CATALOG',
        ];
    }

    /**
     * @return array{coordinates: list<array{0: float, 1: float}>, distance_km: float, provider: string}
     */
    public function buildCurvedTruckFallback(float $fromLat, float $fromLng, float $toLat, float $toLng): array
    {
        $dLat = $toLat - $fromLat;
        $dLng = $toLng - $fromLng;
        $len = hypot($dLat, $dLng) ?: 1.0;
        $perpLat = -$dLng / $len;
        $perpLng = $dLat / $len;
        $waypoints = [[$fromLat, $fromLng]];

        foreach ([0.25 => 0.08, 0.50 => -0.06, 0.75 => 0.05] as $t => $bend) {
            $waypoints[] = [
                $fromLat + ($dLat * $t) + ($perpLat * $len * $bend),
                $fromLng + ($dLng * $t) + ($perpLng * $len * $bend),
            ];
        }
        $waypoints[] = [$toLat, $toLng];

        $coords = $this->catmullRomSpline($waypoints, 6);

        return [
            'coordinates' => $coords,
            'distance_km' => round($this->polylineDistanceKm($coords) * 1.15, 2),
            'provider' => 'FALLBACK',
        ];
    }

    /**
     * @param  list<array{0: float, 1: float}>  $coords
     */
    public function polylineDistanceKm(array $coords): float
    {
        $total = 0.0;
        for ($i = 1, $n = count($coords); $i < $n; $i++) {
            $total += BaseMapBuilder::haversineKm(
                (float) $coords[$i - 1][1],
                (float) $coords[$i - 1][0],
                (float) $coords[$i][1],
                (float) $coords[$i][0]
            );
        }

        return round($total, 2);
    }

    /**
     * @param  array<string, array{0: float, 1: float}>  $nodes
     */
    private function nearestNode(float $lat, float $lng, array $nodes): ?string
    {
        $bestId = null;
        $bestDist = null;
        foreach ($nodes as $id => $pt) {
            $dist = BaseMapBuilder::haversineKm($lat, $lng, (float) $pt[0], (float) $pt[1]);
            if ($bestDist === null || $dist < $bestDist) {
                $bestDist = $dist;
                $bestId = $id;
            }
        }

        return $bestId;
    }

    /**
     * @param  array<string, array{0: float, 1: float}>  $nodes
     * @param  list<array{0: string, 1: string}>  $edges
     * @return list<string>
     */
    private function dijkstra(string $start, string $end, array $nodes, array $edges): array
    {
        if ($start === $end) {
            return [$start];
        }

        $adj = [];
        foreach ($edges as [$u, $v]) {
            if (! isset($nodes[$u], $nodes[$v])) {
                continue;
            }
            $w = BaseMapBuilder::haversineKm($nodes[$u][0], $nodes[$u][1], $nodes[$v][0], $nodes[$v][1]);
            $adj[$u][$v] = $w;
            $adj[$v][$u] = $w;
        }

        $dist = [$start => 0.0];
        $prev = [];
        $unvisited = array_fill_keys(array_keys($nodes), true);

        while ($unvisited !== []) {
            $curr = null;
            foreach ($unvisited as $nodeId => $_) {
                if (isset($dist[$nodeId]) && ($curr === null || $dist[$nodeId] < $dist[$curr])) {
                    $curr = $nodeId;
                }
            }
            if ($curr === null || $curr === $end) {
                break;
            }
            unset($unvisited[$curr]);

            foreach ($adj[$curr] ?? [] as $next => $weight) {
                if (! isset($unvisited[$next])) {
                    continue;
                }
                $alt = $dist[$curr] + $weight;
                if (! isset($dist[$next]) || $alt < $dist[$next]) {
                    $dist[$next] = $alt;
                    $prev[$next] = $curr;
                }
            }
        }

        if (! isset($prev[$end])) {
            return [$start, $end];
        }

        $path = [];
        $step = $end;
        while ($step !== null) {
            array_unshift($path, $step);
            $step = $prev[$step] ?? null;
        }

        return $path;
    }

    /**
     * @param  list<array{0: float, 1: float}>  $points
     * @return list<array{0: float, 1: float}>
     */
    private function catmullRomSpline(array $points, int $samplesPerSegment): array
    {
        $n = count($points);
        if ($n < 2) {
            return [];
        }
        $coords = [];
        for ($i = 0; $i < $n - 1; $i++) {
            $p0 = $points[max(0, $i - 1)];
            $p1 = $points[$i];
            $p2 = $points[$i + 1];
            $p3 = $points[min($n - 1, $i + 2)];

            for ($s = 0; $s < $samplesPerSegment; $s++) {
                $t = $s / $samplesPerSegment;
                $t2 = $t * $t;
                $t3 = $t2 * $t;
                $lat = 0.5 * ((2 * $p1[0]) + (-$p0[0] + $p2[0]) * $t + (2 * $p0[0] - 5 * $p1[0] + 4 * $p2[0] - $p3[0]) * $t2 + (-$p0[0] + 3 * $p1[0] - 3 * $p2[0] + $p3[0]) * $t3);
                $lng = 0.5 * ((2 * $p1[1]) + (-$p0[1] + $p2[1]) * $t + (2 * $p0[1] - 5 * $p1[1] + 4 * $p2[1] - $p3[1]) * $t2 + (-$p0[1] + 3 * $p1[1] - 3 * $p2[1] + $p3[1]) * $t3);
                $coords[] = [round($lng, 5), round($lat, 5)];
            }
        }
        $last = end($points);
        $coords[] = [round($last[1], 5), round($last[0], 5)];

        return $coords;
    }
}
