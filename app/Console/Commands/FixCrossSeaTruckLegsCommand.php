<?php

namespace App\Console\Commands;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\RouteGeometryCache;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use App\Modules\Shared\Services\Routing\CorridorGraphResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class FixCrossSeaTruckLegsCommand extends Command
{
    protected $signature = 'fastcargo:fix-cross-sea-truck-legs';

    protected $description = 'Reassign legacy cross-island TRUCK shipment legs to SEA/AIR and purge stale FALLBACK road geometry caches.';

    public function handle(CorridorGraphResolver $resolver, RouteGeometryService $geometry): int
    {
        $truckLegs = OpsShipmentLeg::with(['fromHub', 'toHub', 'cargoBooking'])
            ->where('transport_mode', OpsShipmentLeg::MODE_TRUCK)
            ->get();

        $scannedLegs = $truckLegs->count();
        $fixedLegs = 0;

        foreach ($truckLegs as $leg) {
            if (! $leg->fromHub || ! $leg->toHub) {
                continue;
            }

            if ($resolver->areHubsLandConnected($leg->fromHub, $leg->toHub)) {
                continue;
            }

            $newMode = ($leg->cargoBooking?->service_tier === OpsCargoBooking::SERVICE_TIER_EXPRESS
                && $leg->fromHub->port_type === 'AIRPORT'
                && $leg->toHub->port_type === 'AIRPORT')
                ? OpsShipmentLeg::MODE_AIR
                : OpsShipmentLeg::MODE_SEA;

            $segment = $geometry->resolveSegment(
                $newMode,
                (float) $leg->fromHub->latitude,
                (float) $leg->fromHub->longitude,
                (float) $leg->toHub->latitude,
                (float) $leg->toHub->longitude,
            );

            $resolvedKm = (float) ($segment['distance_km'] ?? 0.0);
            $distanceKm = $resolvedKm > 0.0 ? round($resolvedKm, 2) : $leg->distance_km;

            $leg->update([
                'transport_mode' => $newMode,
                'distance_km' => $distanceKm,
            ]);
            $fixedLegs++;
        }

        $deletedCacheRows = 0;
        $fallbackRows = RouteGeometryCache::where('transport_mode', OpsShipmentLeg::MODE_TRUCK)
            ->where('provider', 'FALLBACK')
            ->get();

        foreach ($fallbackRows as $row) {
            $isOverLimit = (float) ($row->distance_km ?? 0.0) > 50.0;
            $isCrossIsland = false;

            if (preg_match('/^TRUCK:(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?):(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)$/', (string) $row->cache_key, $m)) {
                $isCrossIsland = ! $geometry->isPointsLandConnected((float) $m[1], (float) $m[2], (float) $m[3], (float) $m[4]);
            }

            if (! $isOverLimit && ! $isCrossIsland) {
                continue;
            }

            try {
                Cache::forget('route_geom:'.$row->cache_key);
            } catch (Throwable) {
                // Continue DB cleanup if Redis cache is unreachable.
            }

            $row->delete();
            $deletedCacheRows++;
        }

        $remainingCrossIsland = OpsShipmentLeg::with(['fromHub', 'toHub'])
            ->where('transport_mode', OpsShipmentLeg::MODE_TRUCK)
            ->get()
            ->filter(fn (OpsShipmentLeg $leg): bool => $leg->fromHub && $leg->toHub && ! $resolver->areHubsLandConnected($leg->fromHub, $leg->toHub))
            ->count();

        $this->info("Scanned TRUCK legs: {$scannedLegs}");
        $this->info("Fixed cross-island TRUCK legs: {$fixedLegs}");
        $this->info("Deleted stale FALLBACK cache rows: {$deletedCacheRows}");
        $this->info("Remaining cross-island TRUCK legs: {$remainingCrossIsland}");

        return self::SUCCESS;
    }
}
