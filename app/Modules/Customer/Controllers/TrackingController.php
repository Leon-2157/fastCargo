<?php

namespace App\Modules\Customer\Controllers;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class TrackingController extends Controller
{
    public function __construct(private readonly LiveTelemetryCacheService $telemetryCache) {}

    public function index(Request $request): RedirectResponse
    {
        return redirect()->route('customer.bookings.index', ['status' => 'ACTIVE_TRANSIT']);
    }

    public function show(string $id)
    {
        $user = Auth::guard('customer')->user();

        $booking = OpsCargoBooking::where('shipper_id', $user->id)
            ->where('id', $id)
            ->with([
                'originHub',
                'destinationHub',
                'shipmentLegs' => fn ($q) => $q->orderBy('sequence_order')->with(['fromHub', 'toHub']),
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
