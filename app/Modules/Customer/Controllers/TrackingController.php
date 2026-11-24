<?php

namespace App\Modules\Customer\Controllers;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Services\CountryDirectoryService;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class TrackingController extends Controller
{
    public function __construct(private readonly LiveTelemetryCacheService $telemetryCache) {}

    /**
     * Map view of all active customer cargo shipments.
     */
    public function index(Request $request)
    {
        $user = Auth::guard('customer')->user();

        $activeShipments = OpsCargoBooking::where('shipper_id', $user->id)
            ->paidSettled()
            ->whereNotIn('cargo_status', [OpsCargoBooking::STATUS_DELIVERED, OpsCargoBooking::STATUS_CANCELLED, OpsCargoBooking::STATUS_FAILED])
            ->with([
                'originHub',
                'destinationHub',
                'route.originPort',
                'route.destinationPort',
                'shipmentLegs.fromHub',
                'shipmentLegs.toHub',
                'trackingEvents' => fn ($q) => $q->latest('event_timestamp')->take(1),
            ])
            ->latest()
            ->get();

        $liveByBooking = $this->telemetryCache->getManyForBookings($activeShipments->pluck('id')->all());

        $shipmentsMapData = $activeShipments->map(function (OpsCargoBooking $s) use ($liveByBooking): array {
            $originHub = $s->originHub ?? $s->route?->originPort;
            $destHub = $s->destinationHub ?? $s->route?->destinationPort;
            $latestEvent = $s->trackingEvents->first();
            $live = $liveByBooking[$s->id] ?? null;

            $originLat = (float) ($s->origin_lat ?? $originHub?->latitude ?? -6.1050);
            $originLng = (float) ($s->origin_lng ?? $originHub?->longitude ?? 106.8847);
            $destLat = (float) ($s->destination_lat ?? $destHub?->latitude ?? 1.2654);
            $destLng = (float) ($s->destination_lng ?? $destHub?->longitude ?? 103.8198);

            $currLat = (float) ($live['latitude'] ?? $latestEvent?->latitude ?? $originLat);
            $currLng = (float) ($live['longitude'] ?? $latestEvent?->longitude ?? $originLng);

            $inTransitLeg = $s->shipmentLegs->firstWhere('status', OpsShipmentLeg::STATUS_IN_TRANSIT)
                ?? $s->shipmentLegs->firstWhere('status', OpsShipmentLeg::STATUS_ARRIVED_HUB)
                ?? $s->shipmentLegs->firstWhere('status', OpsShipmentLeg::STATUS_ASSIGNED);
            $mode = $live['transport_mode']
                ?? $inTransitLeg?->transport_mode
                ?? $s->route?->transport_mode
                ?? ($s->service_tier === OpsCargoBooking::SERVICE_TIER_EXPRESS ? OpsShipmentLeg::MODE_AIR : OpsShipmentLeg::MODE_SEA);

            $segments = app(RouteGeometryService::class)->buildBookingGeometryPayload($s)['segments'];
            $directory = app(CountryDirectoryService::class);

            return [
                'id' => $s->id,
                'tracking_number' => $s->tracking_number,
                'cargo_status' => $s->cargo_status,
                'origin_code' => $originHub?->id ?? 'Origin',
                'dest_code' => $destHub?->id ?? 'Dest',
                'origin' => [$originLat, $originLng],
                'destination' => [$destLat, $destLng],
                'current' => [$currLat, $currLng],
                'transport_mode' => $mode,
                'heading' => (float) ($live['heading_degrees'] ?? 0.0),
                'segments' => $segments,
                'route_label' => $directory->formatHubLabel($originHub).' → '.$directory->formatHubLabel($destHub),
                'carrier_name' => $live['carrier_name'] ?? null,
                'speed_knots' => $live['speed_knots'] ?? null,
                'fraction' => $live['fraction'] ?? null,
                'detail_url' => route('customer.tracking.show', $s->id, false),
            ];
        })->values()->all();

        return view('customer.tracking_events.index', [
            'role' => 'customer',
            'activeShipments' => $activeShipments,
            'shipmentsMapData' => $shipmentsMapData,
        ]);
    }

    /**
     * Detailed shipment tracking view with interactive 3D Globe & telemetry.
     */
    public function show(string $id)
    {
        $user = Auth::guard('customer')->user();

        $booking = OpsCargoBooking::where('shipper_id', $user->id)
            ->where('id', $id)
            ->with([
                'originHub',
                'destinationHub',
                'shipmentLegs.fromHub',
                'shipmentLegs.toHub',
                'route.originPort',
                'route.destinationPort',
                'items',
                'trackingEvents' => fn ($q) => $q->orderBy('event_timestamp', 'desc'),
                'manifests',
            ])
            ->firstOrFail();

        return view('customer.tracking_events.show', [
            'role' => 'customer',
            'booking' => $booking,
            'routeGeometry' => app(RouteGeometryService::class)->buildBookingGeometryPayload($booking, 'detailed'),
            'liveSnapshot' => $this->telemetryCache->buildBookingSnapshot($booking),
        ]);
    }

    public function liveTelemetry(string $id): JsonResponse
    {
        $user = Auth::guard('customer')->user();

        $booking = OpsCargoBooking::where('shipper_id', $user->id)
            ->where('id', $id)
            ->with(['shipmentLegs', 'originHub', 'destinationHub', 'route.originPort', 'route.destinationPort'])
            ->firstOrFail();

        return response()->json($this->telemetryCache->buildBookingSnapshot($booking));
    }
}
