<?php

namespace App\Modules\Customer\Controllers;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Services\CountryDirectoryService;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class TrackingController extends Controller
{
    public function __construct(
        private readonly LiveTelemetryCacheService $telemetryCache,
        private readonly CountryDirectoryService $directory,
    ) {}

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
                'shipmentLegs' => fn ($q) => $q->orderBy('sequence_order')->with(['fromHub', 'toHub']),
                'trackingEvents' => fn ($q) => $q->latest('event_timestamp')->take(1),
            ])
            ->latest()
            ->get();

        $bookingIds = $activeShipments->pluck('id')->all();
        $liveByBooking = $this->telemetryCache->getManyForBookings($bookingIds);
        $geometryService = app(RouteGeometryService::class);

        $shipmentsMapData = $activeShipments->map(fn (OpsCargoBooking $s) => $this->mapShipmentEntry($s, $liveByBooking[$s->id] ?? null, $geometryService))->values()->all();

        $modeCounts = ['ALL' => count($shipmentsMapData), 'SEA' => 0, 'AIR' => 0, 'TRUCK' => 0];
        $statusCounts = ['in_transit' => 0, 'booked' => 0, 'on_hold' => 0];
        foreach ($shipmentsMapData as $item) {
            $modeKey = $item['mode_key'];
            if (isset($modeCounts[$modeKey])) {
                $modeCounts[$modeKey]++;
            }
            if (in_array($item['cargo_status'], ['IN_TRANSIT', 'SAILING', 'OUT_FOR_DELIVERY'], true)) {
                $statusCounts['in_transit']++;
            } elseif (in_array($item['cargo_status'], OpsCargoBooking::HOLDS, true)) {
                $statusCounts['on_hold']++;
            } else {
                $statusCounts['booked']++;
            }
        }

        $recentMilestones = empty($bookingIds) ? [] : OpsTrackingEvent::whereIn('cargo_booking_id', $bookingIds)
            ->with('cargoBooking:id,tracking_number,cargo_status')
            ->latest('event_timestamp')
            ->orderByDesc('id')
            ->limit(4)
            ->get()
            ->map(fn (OpsTrackingEvent $ev): array => [
                'booking_id' => $ev->cargo_booking_id,
                'tracking_number' => $ev->cargoBooking?->tracking_number ?? '',
                'event_name' => $ev->event_name,
                'time_human' => ($ev->event_timestamp ?? $ev->created_at)?->diffForHumans() ?? '',
            ])
            ->all();

        return view('customer.tracking_events.index', [
            'role' => 'customer',
            'activeShipments' => $activeShipments,
            'shipmentsMapData' => $shipmentsMapData,
            'fleetSummary' => ['modes' => $modeCounts, 'statuses' => $statusCounts],
            'recentMilestones' => $recentMilestones,
        ]);
    }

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

    private function mapShipmentEntry(OpsCargoBooking $s, ?array $live, RouteGeometryService $geometryService): array
    {
        $originHub = $s->originHub ?? $s->route?->originPort;
        $destHub = $s->destinationHub ?? $s->route?->destinationPort;
        $latestEvent = $s->trackingEvents->first();

        $originLat = (float) ($s->origin_lat ?? $originHub?->latitude ?? -6.1050);
        $originLng = (float) ($s->origin_lng ?? $originHub?->longitude ?? 106.8847);
        $destLat = (float) ($s->destination_lat ?? $destHub?->latitude ?? 1.2654);
        $destLng = (float) ($s->destination_lng ?? $destHub?->longitude ?? 103.8198);

        $currLat = (float) ($live['latitude'] ?? $latestEvent?->latitude ?? $originLat);
        $currLng = (float) ($live['longitude'] ?? $latestEvent?->longitude ?? $originLng);

        $legs = $s->shipmentLegs;
        $inTransitLeg = $legs->firstWhere('status', OpsShipmentLeg::STATUS_IN_TRANSIT)
            ?? $legs->firstWhere('status', OpsShipmentLeg::STATUS_ARRIVED_HUB)
            ?? $legs->firstWhere('status', OpsShipmentLeg::STATUS_ASSIGNED);
        $rawMode = strtoupper((string) ($live['transport_mode']
            ?? $inTransitLeg?->transport_mode
            ?? $s->route?->transport_mode
            ?? ($s->service_tier === OpsCargoBooking::SERVICE_TIER_EXPRESS ? OpsShipmentLeg::MODE_AIR : OpsShipmentLeg::MODE_SEA)));
        $modeKey = match ($rawMode) {
            'AIR', 'FLIGHT' => 'AIR',
            'TRUCK', 'LAND', 'ROAD' => 'TRUCK',
            default => 'SEA',
        };

        $totalLegs = $legs->count();
        $completedLegs = $legs->where('status', OpsShipmentLeg::STATUS_COMPLETED)->count();
        $activeFraction = $inTransitLeg?->status === OpsShipmentLeg::STATUS_IN_TRANSIT ? (float) ($live['fraction'] ?? 0.5) : 0.0;
        $progressPct = $totalLegs > 0
            ? (int) min(99, max(0, round((($completedLegs + $activeFraction) / $totalLegs) * 100)))
            : ($s->cargo_status === 'SAILING' || $s->cargo_status === 'IN_TRANSIT' ? 50 : 0);

        $originLabel = $this->directory->formatHubLabel($originHub) ?: ($originHub?->name ?? 'Origin');
        $destLabel = $this->directory->formatHubLabel($destHub) ?: ($destHub?->name ?? 'Destination');
        $etaTarget = $legs->last()?->sla_due_at;

        return [
            'id' => $s->id,
            'tracking_number' => $s->tracking_number,
            'service_tier' => $s->service_tier ?: 'REGULAR',
            'cargo_status' => $s->cargo_status,
            'origin_code' => $originHub?->id ?? 'Origin',
            'dest_code' => $destHub?->id ?? 'Dest',
            'origin_label' => $originLabel,
            'dest_label' => $destLabel,
            'origin' => [$originLat, $originLng],
            'destination' => [$destLat, $destLng],
            'current' => [$currLat, $currLng],
            'transport_mode' => $modeKey,
            'mode_key' => $modeKey,
            'heading' => (float) ($live['heading_degrees'] ?? 0.0),
            'segments' => $geometryService->buildBookingGeometryPayload($s)['segments'],
            'route_label' => $originLabel.' → '.$destLabel,
            'progress_pct' => $progressPct,
            'latest_event' => $latestEvent?->event_name ?? __('tracking.scheduled_transit'),
            'latest_event_human' => ($latestEvent?->event_timestamp ?? $latestEvent?->created_at)?->diffForHumans(),
            'carrier_name' => $live['carrier_name'] ?? null,
            'speed_knots' => $live['speed_knots'] ?? null,
            'eta_label' => $etaTarget ? $etaTarget->translatedFormat('d M Y, H:i') : null,
            'fraction' => $live['fraction'] ?? null,
            'detail_url' => route('customer.tracking.show', $s->id, false),
            'legs' => $legs->map(fn (OpsShipmentLeg $leg): array => [
                'seq' => $leg->sequence_order,
                'type' => ucwords(strtolower(str_replace('_', ' ', (string) $leg->leg_type))),
                'mode' => strtoupper((string) $leg->transport_mode) === 'LAND' ? 'TRUCK' : strtoupper((string) $leg->transport_mode),
                'status' => $leg->status,
                'from' => $this->directory->formatHubLabel($leg->fromHub) ?: ($leg->fromHub?->city ?? $originLabel),
                'to' => $this->directory->formatHubLabel($leg->toHub) ?: ($leg->toHub?->city ?? $destLabel),
                'distance_km' => $leg->distance_km ? round((float) $leg->distance_km) : null,
            ])->values()->all(),
        ];
    }
}
