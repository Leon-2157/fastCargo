<?php

namespace App\Modules\Landing\Controllers;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use App\Modules\Shared\Services\PublicPortalContextService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

class TrackingPublicController extends Controller
{
    public function __construct(private readonly LiveTelemetryCacheService $telemetryCache) {}

    // Expose public tracking milestones while keeping commercial documents behind customer auth.
    public function show(Request $request, string $trackingNumber)
    {
        $booking = OpsCargoBooking::where('tracking_number', $trackingNumber)
            ->with([
                'originHub',
                'destinationHub',
                'shipmentLegs.fromHub',
                'shipmentLegs.toHub',
                'route.originPort',
                'route.destinationPort',
                'trackingEvents' => fn ($q) => $q->latestTimeline()->take(8),
            ])
            ->first();

        $waSupportPhone = PublicPortalContextService::waSupportPhone();
        $demoTrackingNumber = PublicPortalContextService::demoTrackingNumber();

        if (! $booking) {
            return view('landing.tracking-not-found', compact('trackingNumber', 'waSupportPhone', 'demoTrackingNumber'));
        }

        // Redirect signed-in owners on the customer domain to their authenticated tracking view.
        if (
            $request->getHost() === config('app.domains.customer')
            && Auth::guard('customer')->check()
            && (string) Auth::guard('customer')->id() === (string) $booking->shipper_id
        ) {
            return redirect()->route('customer.tracking.show', $booking->id);
        }

        return view('landing.tracking', [
            'booking' => $booking,
            'routeGeometry' => Arr::only(
                app(RouteGeometryService::class)->buildBookingGeometryPayload($booking, maskLocalCoords: true),
                ['tracking_number', 'detail_level', 'segments', 'hubs', 'full_coordinates'],
            ),
            'liveSnapshot' => $this->publicSnapshot($booking),
            'waSupportPhone' => $waSupportPhone,
            'demoTrackingNumber' => $demoTrackingNumber,
        ]);
    }

    public function liveTelemetry(string $trackingNumber): JsonResponse
    {
        $booking = OpsCargoBooking::where('tracking_number', $trackingNumber)
            ->with(['shipmentLegs', 'originHub', 'destinationHub', 'route.originPort', 'route.destinationPort'])
            ->firstOrFail();

        return response()->json($this->publicSnapshot($booking));
    }

    private function publicSnapshot(OpsCargoBooking $booking): array
    {
        $snapshot = Arr::only($this->telemetryCache->buildBookingSnapshot($booking, maskLocalCoords: true), [
            'tracking_number', 'cargo_status', 'active_leg_id', 'active_mode', 'live', 'legs', 'events',
        ]);

        // Cache frames are shared with private telemetry; publish only the public map fields.
        if ($snapshot['live'] !== null) {
            $snapshot['live'] = Arr::only($snapshot['live'], [
                'tracking_number', 'position_source', 'leg_id', 'sequence_order', 'leg_type',
                'transport_mode', 'carrier_name', 'corridor', 'latitude', 'longitude',
                'is_local_delivery', 'speed_knots', 'heading_degrees', 'geometry', 'started_at',
                'duration_ms', 'fraction', 'step', 'total_steps', 'status', 'recorded_at',
            ]);
        }

        return $snapshot;
    }
}
