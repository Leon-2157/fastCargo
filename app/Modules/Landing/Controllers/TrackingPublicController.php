<?php

namespace App\Modules\Landing\Controllers;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use App\Modules\Shared\Services\PublicPortalContextService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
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
                'trackingEvents' => fn ($q) => $q->latest('event_timestamp')->take(8),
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
            'routeGeometry' => app(RouteGeometryService::class)->buildBookingGeometryPayload($booking, 'detailed', true),
            'liveSnapshot' => $this->telemetryCache->buildBookingSnapshot($booking, true),
            'waSupportPhone' => $waSupportPhone,
            'demoTrackingNumber' => $demoTrackingNumber,
        ]);
    }

    public function liveTelemetry(string $trackingNumber): JsonResponse
    {
        $booking = OpsCargoBooking::where('tracking_number', $trackingNumber)
            ->with(['shipmentLegs', 'originHub', 'destinationHub', 'route.originPort', 'route.destinationPort'])
            ->firstOrFail();

        return response()->json($this->telemetryCache->buildBookingSnapshot($booking, true));
    }
}
