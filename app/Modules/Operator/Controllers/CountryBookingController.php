<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Operator\Services\LegExecutionService;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\Services\Maps\BaseMapBuilder;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class CountryBookingController extends Controller
{
    public function __construct(
        private readonly LegExecutionService $legExecution,
        private readonly LiveTelemetryCacheService $telemetryCache
    ) {}

    public function index(Request $request): View
    {
        $profile = Auth::guard('operator')->user()->operatorProfile;
        $countryCode = strtoupper((string) ($profile?->country_code ?? 'ID'));

        $baseQuery = OpsCargoBooking::query()
            ->forOperatorCountry($profile)
            ->whereHas('invoices', fn ($iq) => $iq->whereIn('payment_status', [
                AdmInvoice::STATUS_PAID_SETTLED,
                AdmInvoice::STATUS_REFUNDED,
                AdmInvoice::STATUS_PARTIALLY_REFUNDED,
            ]));

        $query = (clone $baseQuery)
            ->with([
                'shipper:id,name',
                'originHub',
                'destinationHub',
                'route.originPort',
                'route.destinationPort',
                'shipmentLegs.fromHub',
                'shipmentLegs.toHub',
                'invoices' => fn ($iq) => $iq->latest(),
                'trackingEvents' => fn ($q) => $q->latest('event_timestamp')->limit(1),
            ])
            ->latest();

        if ($request->filled('status') && $request->status !== 'ALL') {
            $query->where('cargo_status', $request->status);
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->search);
            $query->where('tracking_number', 'LIKE', "%{$term}%");
        }

        $bookings = $query->paginate(12)->withQueryString();

        $stats = [
            'all' => (clone $baseQuery)->count(),
            'booked' => (clone $baseQuery)->where('cargo_status', OpsCargoBooking::STATUS_BOOKED)->count(),
            'in_transit' => (clone $baseQuery)->whereIn('cargo_status', [
                OpsCargoBooking::STATUS_IN_TRANSIT,
                OpsCargoBooking::STATUS_SAILING,
                OpsCargoBooking::STATUS_GATE_IN,
                'OUT_FOR_DELIVERY',
            ])->count(),
            'delivered' => (clone $baseQuery)->where('cargo_status', OpsCargoBooking::STATUS_DELIVERED)->count(),
        ];

        $actionableCounts = [];
        foreach ($bookings as $booking) {
            $actionableCounts[$booking->id] = $booking->shipmentLegs->filter(function (OpsShipmentLeg $leg) use ($profile): bool {
                if (in_array($leg->status, [OpsShipmentLeg::STATUS_PENDING, OpsShipmentLeg::STATUS_ASSIGNED], true)) {
                    return $this->legExecution->canDispatchLeg($leg, $profile);
                }

                if (in_array($leg->status, [OpsShipmentLeg::STATUS_IN_TRANSIT, OpsShipmentLeg::STATUS_ARRIVED_HUB], true)) {
                    return $this->legExecution->canHandoverLeg($leg, $profile);
                }

                return false;
            })->count();
        }

        return view('operator.country.cargo_bookings.index', [
            'role' => 'operator',
            'profile' => $profile,
            'countryCode' => $countryCode,
            'bookings' => $bookings,
            'stats' => $stats,
            'actionableCounts' => $actionableCounts,
        ]);
    }

    public function show(string $bookingId): View
    {
        $profile = Auth::guard('operator')->user()->operatorProfile;
        $countryCode = strtoupper((string) ($profile?->country_code ?? 'ID'));

        $booking = OpsCargoBooking::query()
            ->forOperatorCountry($profile)
            ->whereHas('invoices', fn ($iq) => $iq->whereIn('payment_status', ['PAID_SETTLED', 'REFUNDED', 'PARTIALLY_REFUNDED']))
            ->with([
                'shipper:id,name,email,phone',
                'originHub',
                'destinationHub',
                'route.originPort',
                'route.destinationPort',
                'shipmentLegs.fromHub',
                'shipmentLegs.toHub',
                'shipmentLegs.assignedOperator.user:id,name',
                'invoices' => fn ($iq) => $iq->latest(),
                'escrowLedger',
                'items',
                'trackingEvents' => fn ($q) => $q->orderBy('event_timestamp', 'desc'),
            ])
            ->findOrFail($bookingId);

        $isBookingHalted = $booking->isExecutionHalted()
            || ($booking->escrowLedger?->isFrozenOrRefunded() ?? false)
            || $booking->shipmentLegs->contains('status', OpsShipmentLeg::STATUS_FAILED);

        $priorPendingMap = [];
        foreach ($booking->shipmentLegs as $leg) {
            $hasUnfinishedPrior = $booking->shipmentLegs
                ->where('sequence_order', '<', $leg->sequence_order)
                ->contains(fn (OpsShipmentLeg $prev): bool => ! in_array($prev->status, [
                    OpsShipmentLeg::STATUS_HANDED_OVER,
                    OpsShipmentLeg::STATUS_COMPLETED,
                ], true));

            $priorPendingMap[$leg->id] = $hasUnfinishedPrior;
        }

        $canDispatchMap = [];
        $canHandoverMap = [];
        foreach ($booking->shipmentLegs as $leg) {
            $canDispatchMap[$leg->id] = ! $isBookingHalted
                && empty($priorPendingMap[$leg->id])
                && in_array($leg->status, [OpsShipmentLeg::STATUS_PENDING, OpsShipmentLeg::STATUS_ASSIGNED], true)
                && $this->legExecution->canDispatchLeg($leg, $profile);

            $canHandoverMap[$leg->id] = ! $isBookingHalted
                && in_array($leg->status, [OpsShipmentLeg::STATUS_IN_TRANSIT, OpsShipmentLeg::STATUS_ARRIVED_HUB], true)
                && $this->legExecution->canHandoverLeg($leg, $profile);
        }

        return view('operator.country.cargo_bookings.show', [
            'role' => 'operator',
            'profile' => $profile,
            'countryCode' => $countryCode,
            'booking' => $booking,
            'canDispatchMap' => $canDispatchMap,
            'canHandoverMap' => $canHandoverMap,
            'priorPendingMap' => $priorPendingMap,
            'routeGeometry' => app(RouteGeometryService::class)->buildBookingGeometryPayload($booking, 'detailed'),
            'liveSnapshot' => $this->telemetryCache->buildBookingSnapshot($booking),
            'isTerminal' => in_array($booking->cargo_status, BaseMapBuilder::TERMINAL_BOOKING_STATUSES, true),
        ]);
    }

    public function liveTelemetry(string $bookingId): JsonResponse
    {
        $profile = Auth::guard('operator')->user()->operatorProfile;

        $booking = OpsCargoBooking::query()
            ->forOperatorCountry($profile)
            ->whereHas('invoices', fn ($iq) => $iq->whereIn('payment_status', [
                AdmInvoice::STATUS_PAID_SETTLED,
                AdmInvoice::STATUS_REFUNDED,
                AdmInvoice::STATUS_PARTIALLY_REFUNDED,
            ]))
            ->with(['shipmentLegs', 'originHub', 'destinationHub', 'route.originPort', 'route.destinationPort'])
            ->findOrFail($bookingId);

        return response()->json($this->telemetryCache->buildBookingSnapshot($booking));
    }
}
