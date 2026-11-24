<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\CountryDirectoryService;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class FleetTelemetryController extends Controller
{
    /**
     * Display live fleet AIS and vehicle telemetry map.
     */
    public function index()
    {
        $profile = Auth::guard('operator')->user()?->operatorProfile;

        $activeManifests = OpsManifest::forOperatorHub($profile)
            ->with(['originPort', 'destinationPort', 'items', 'fleetTelemetries' => fn ($q) => $q->latest('recorded_at')->limit(1)])
            ->whereIn('status', ['LOCKED_SEALED', 'SAILING', 'ARRIVED'])
            ->get();

        $activeBookings = OpsCargoBooking::forOperatorHub($profile)
            ->paidSettled()
            ->with([
                'originHub', 'destinationHub', 'route.originPort', 'route.destinationPort',
                'shipmentLegs.fromHub', 'shipmentLegs.toHub',
                'trackingEvents' => fn ($q) => $q->latest('event_timestamp')->take(1),
            ])
            ->whereIn('cargo_status', ['GATE_IN', 'CUSTOMS_INSPECTION', 'SAILING', 'IN_TRANSIT'])
            ->get();

        $liveByBooking = app(LiveTelemetryCacheService::class)->getManyForBookings($activeBookings->pluck('id')->all());
        $geomService = app(RouteGeometryService::class);

        $fleetEntities = $this->buildFleetEntities($activeManifests, $activeBookings, $liveByBooking, $geomService);

        $referencedIds = collect([$profile?->assigned_hub_id])
            ->merge($activeManifests->pluck('origin_port_id'))
            ->merge($activeManifests->pluck('destination_port_id'))
            ->merge($activeBookings->pluck('origin_hub_id'))
            ->merge($activeBookings->pluck('destination_hub_id'))
            ->merge($activeBookings->map(fn ($b) => $b->route?->origin_port_id))
            ->merge($activeBookings->map(fn ($b) => $b->route?->destination_port_id))
            ->filter()
            ->unique()
            ->values();

        $countryCode = $profile?->country_code ? strtoupper((string) $profile->country_code) : null;

        $activeHubMetrics = Port::query()
            ->activeApproved()
            ->get()
            ->sortBy(function (Port $port) use ($profile, $referencedIds, $countryCode): array {
                $isAssigned = $profile?->assigned_hub_id === $port->id ? 0 : 1;
                $isReferenced = $referencedIds->contains($port->id) ? 0 : 1;
                $isCountry = ($countryCode && strtoupper((string) $port->country_code) === $countryCode) ? 0 : 1;
                $isGateway = $port->hub_tier === Port::TIER_GATEWAY ? 0 : 1;

                return [$isAssigned, $isReferenced, $isCountry, $isGateway, (string) $port->id];
            })
            ->take(6)
            ->map(function (Port $port) use ($activeManifests, $activeBookings): array {
                $manifestsCount = $activeManifests->filter(
                    fn ($m): bool => $m->origin_port_id === $port->id || $m->destination_port_id === $port->id
                )->count();

                $cargoCount = $activeBookings->filter(
                    fn ($b): bool => $b->origin_hub_id === $port->id
                        || $b->destination_hub_id === $port->id
                        || $b->route?->origin_port_id === $port->id
                        || $b->route?->destination_port_id === $port->id
                )->count();

                return [
                    'code' => (string) $port->id,
                    'name' => (string) $port->name,
                    'city' => (string) $port->city,
                    'country' => (string) $port->country_code,
                    'mode' => match ($port->port_type) {
                        'AIRPORT' => 'AIR',
                        'LAND_HUB' => 'ROAD',
                        default => 'SEA',
                    },
                    'manifests_count' => $manifestsCount,
                    'cargo_count' => $cargoCount,
                    'status' => ($manifestsCount + $cargoCount) > 0 ? 'ACTIVE TRAFFIC' : 'OPERATIONAL',
                ];
            })
            ->values();

        return view('operator.fleet_telemetry.index', [
            'role' => 'operator',
            'activeManifests' => $activeManifests,
            'activeBookings' => $activeBookings,
            'activeHubMetrics' => $activeHubMetrics,
            'fleetEntities' => $fleetEntities,
        ]);
    }

    /**
     * @param  Collection<int, OpsManifest>  $manifests
     * @param  Collection<int, OpsCargoBooking>  $bookings
     * @param  array<string, array<string, mixed>>  $liveByBooking
     * @return list<array<string, mixed>>
     */
    private function buildFleetEntities($manifests, $bookings, array $liveByBooking, RouteGeometryService $geom): array
    {
        $entities = [];
        foreach ($manifests as $m) {
            if (! $m->originPort || ! $m->destinationPort) {
                continue;
            }
            $tel = $m->fleetTelemetries->first();
            $oLat = (float) $m->originPort->latitude;
            $oLng = (float) $m->originPort->longitude;
            $dLat = (float) $m->destinationPort->latitude;
            $dLng = (float) $m->destinationPort->longitude;
            $lat = $tel ? (float) $tel->latitude : ($m->status === 'ARRIVED' ? $dLat : ($m->status === 'SAILING' ? ($oLat + $dLat) / 2 : $oLat));
            $lng = $tel ? (float) $tel->longitude : ($m->status === 'ARRIVED' ? $dLng : ($m->status === 'SAILING' ? ($oLng + $dLng) / 2 : $oLng));
            $seaGeom = $geom->resolveSegment(OpsShipmentLeg::MODE_SEA, $oLat, $oLng, $dLat, $dLng);
            $entities[] = [
                'key' => 'manifest_'.$m->id,
                'id' => $m->id,
                'kind' => 'manifest',
                'mode' => OpsShipmentLeg::MODE_SEA,
                'title' => $m->manifest_number,
                'carrier_name' => $m->vessel_or_vehicle_name,
                'subtitle' => $m->vessel_or_vehicle_name.' ('.$m->voyage_number.')',
                'route' => app(CountryDirectoryService::class)->formatHubLabel($m->originPort).' → '.app(CountryDirectoryService::class)->formatHubLabel($m->destinationPort),
                'status' => $m->status,
                'lat' => $lat,
                'lng' => $lng,
                'heading' => (float) ($tel?->heading_degrees ?? 0.0),
                'speed' => (float) ($tel?->speed_knots ?? 18.5),
                'progress_pct' => $m->status === 'ARRIVED' ? 100 : ($m->status === 'SAILING' ? 50 : 0),
                'detail_url' => route('operator.manifests.show', $m->id, false),
                'overview_geometry' => ['segments' => [['transport_mode' => 'SEA', 'status' => $m->status === 'SAILING' ? 'IN_TRANSIT' : 'PENDING', 'coordinates' => $seaGeom['coordinates']]]],
                'detailed_geometry' => ['segments' => [['transport_mode' => 'SEA', 'status' => $m->status === 'SAILING' ? 'IN_TRANSIT' : 'PENDING', 'coordinates' => $seaGeom['coordinates']]], 'hubs' => [['id' => $m->origin_port_id, 'name' => $m->originPort->name, 'lat' => $oLat, 'lng' => $oLng], ['id' => $m->destination_port_id, 'name' => $m->destinationPort->name, 'lat' => $dLat, 'lng' => $dLng]]],
            ];
        }

        foreach ($bookings as $b) {
            $live = $liveByBooking[$b->id] ?? null;
            $orig = $b->originHub ?? $b->route?->originPort;
            $dest = $b->destinationHub ?? $b->route?->destinationPort;
            $ev = $b->trackingEvents->first();
            $activeLeg = $b->shipmentLegs->firstWhere('status', OpsShipmentLeg::STATUS_IN_TRANSIT)
                ?? $b->shipmentLegs->firstWhere('status', OpsShipmentLeg::STATUS_ARRIVED_HUB)
                ?? $b->shipmentLegs->firstWhere('status', OpsShipmentLeg::STATUS_ASSIGNED);
            $mode = strtoupper((string) ($live['transport_mode'] ?? $activeLeg?->transport_mode ?? $b->route?->transport_mode ?? ($b->service_tier === 'EXPRESS' ? 'AIR' : 'SEA')));
            if ($mode === 'LAND') {
                $mode = 'TRUCK';
            }
            $lat = (float) ($live['latitude'] ?? $ev?->latitude ?? $orig?->latitude ?? -6.105);
            $lng = (float) ($live['longitude'] ?? $ev?->longitude ?? $orig?->longitude ?? 106.8847);
            $step = (int) ($live['step'] ?? 0);
            $totalSteps = max(1, (int) ($live['total_steps'] ?? 1));
            $entities[] = [
                'key' => 'booking_'.$b->id,
                'id' => $b->id,
                'kind' => 'booking',
                'mode' => $mode,
                'title' => $b->tracking_number,
                'subtitle' => $b->cargo_status,
                'route' => app(CountryDirectoryService::class)->formatHubLabel($orig).' → '.app(CountryDirectoryService::class)->formatHubLabel($dest),
                'status' => $b->cargo_status,
                'lat' => $lat,
                'lng' => $lng,
                'heading' => (float) ($live['heading_degrees'] ?? 0.0),
                'speed' => (float) ($live['speed_knots'] ?? ($mode === 'AIR' ? 420.0 : ($mode === 'TRUCK' ? 42.0 : 18.5))),
                'progress_pct' => isset($live['fraction']) ? (int) round(((float) $live['fraction']) * 100) : (int) round(($step / $totalSteps) * 100),
                'detail_url' => route('operator.bookings.show', $b->id, false),
                'overview_geometry' => $geom->buildBookingGeometryPayload($b, 'hub_straight'),
                'detailed_geometry' => $geom->buildBookingGeometryPayload($b, 'detailed'),
            ];
        }

        return $entities;
    }
}
