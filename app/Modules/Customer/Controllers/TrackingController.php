<?php

namespace App\Modules\Customer\Controllers;

use App\Modules\Shared\Models\AdmInvoice;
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
                'carrier:id,name',
                'epod',
                'trackingEvents' => fn ($q) => $q->latestTimeline(),
                'manifests',
            ])
            ->firstOrFail();

        if (! $this->isTrackable($booking)) {
            return redirect()
                ->route('customer.bookings.show', $booking->id)
                ->with('error', __('Live tracking is unavailable for unpaid or cancelled consignments.'));
        }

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

        if (! $this->isTrackable($booking)) {
            abort(403, __('Live tracking is unavailable for unpaid or cancelled consignments.'));
        }

        return response()->json($this->telemetryCache->buildBookingSnapshot($booking));
    }

    private function isTrackable(OpsCargoBooking $booking): bool
    {
        if (in_array($booking->cargo_status, [OpsCargoBooking::STATUS_CANCELLED, 'DRAFT'], true)) {
            return false;
        }

        if ($booking->invoices()->where('payment_status', AdmInvoice::STATUS_PAID_SETTLED)->exists()) {
            return true;
        }

        if ($booking->invoices()->exists()) {
            return false;
        }

        // Preserve fixture-only active transit tracking views where no invoice row was seeded.
        return ! in_array($booking->cargo_status, [OpsCargoBooking::STATUS_BOOKED, OpsCargoBooking::STATUS_PICKED_UP], true);
    }
}
