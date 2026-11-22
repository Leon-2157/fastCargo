<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\Port;
use Illuminate\Routing\Controller;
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
            ->with(['originPort', 'destinationPort', 'items'])
            ->whereIn('status', ['LOCKED_SEALED', 'SAILING', 'ARRIVED'])
            ->get();

        $activeBookings = OpsCargoBooking::forOperatorHub($profile)
            ->paidSettled()
            ->with(['originHub', 'destinationHub', 'route.originPort', 'route.destinationPort', 'trackingEvents' => fn ($q) => $q->latest('event_timestamp')->take(1)])
            ->whereIn('cargo_status', ['GATE_IN', 'CUSTOMS_INSPECTION', 'SAILING', 'IN_TRANSIT'])
            ->get();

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
        ]);
    }
}
