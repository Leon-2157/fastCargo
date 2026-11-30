<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Shared\Models\Carrier;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use App\Modules\Shared\Services\ShipmentFilters;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class AdminShipmentController extends Controller
{
    public function __construct(
        private readonly LiveTelemetryCacheService $telemetryCache,
        private readonly RouteGeometryService $routeGeometryService,
    ) {}

    public function index(Request $request, ShipmentFilters $filters): View
    {
        [$filtered, $size] = $filters->apply($request, OpsCargoBooking::query());
        $bookings = $filtered->with(['originHub', 'destinationHub', 'route.originPort', 'route.destinationPort'])->paginate($size)->withQueryString();
        $shipments = OpsCargoBooking::query();
        $byStatus = (clone $shipments)->selectRaw('cargo_status, COUNT(*) AS total')->groupBy('cargo_status')->pluck('total', 'cargo_status');
        $byCarrier = (clone $shipments)->leftJoin('carriers', 'carriers.id', '=', 'ops_cargo_bookings.carrier_id')
            ->selectRaw('carriers.id, carriers.name, COUNT(*) AS total')->groupBy('carriers.id', 'carriers.name')->get();
        $total = $byStatus->sum();
        $delayed = (clone $shipments)->delayed()->count();
        $comparable = (clone $shipments)->withComparableEta()->count();
        $open = OpsIncidentEscalation::where('handling_status', '!=', 'RESOLVED')->count();
        $affected = OpsIncidentEscalation::where('handling_status', '!=', 'RESOLVED')->distinct()->count('cargo_booking_id');
        $kpis = [
            'Total shipments' => $total,
            'In transit' => $byStatus->only(['IN_TRANSIT', 'SAILING', 'OUT_FOR_DELIVERY'])->sum(),
            'Delivered' => $byStatus->get('DELIVERED', 0),
            'Delayed' => $delayed,
            'Open exceptions' => $open,
            'Delay rate' => $comparable ? number_format(100 * $delayed / $comparable, 1).'%' : __('eta_check.unavailable'),
            'Exception rate' => number_format($total ? 100 * $affected / $total : 0, 1).'%',
        ];
        $carriers = Carrier::orderBy('name')->pluck('name', 'id');
        $ports = Port::orderBy('id')->pluck('name', 'id');

        return view('admin.shipments.index', compact('bookings', 'kpis', 'byStatus', 'byCarrier', 'carriers', 'ports'))->with('role', 'admin');
    }

    public function show(string $booking): View
    {
        $record = OpsCargoBooking::with([
            'shipper:id,name,email',
            'originHub',
            'destinationHub',
            'route.originPort',
            'route.destinationPort',
            'shipmentLegs' => fn ($q) => $q->orderBy('sequence_order')->with(['fromHub', 'toHub', 'assignedOperator.user:id,name']),
            'items',
            'invoices' => fn ($q) => $q->latest(),
            'escrowLedger',
            'carrier:id,name',
            'trackingEvents' => fn ($q) => $q->latestTimeline()->with(['actor:id,name', 'operator.user:id,name']),
            'manifests',
            'epod',
            'inspectionPhotos',
            'customsDocuments',
        ])->findOrFail($booking);

        $customsActorIds = $record->customsDocuments
            ->flatMap(fn ($doc) => [$doc->uploaded_by, $doc->verified_by])
            ->filter()
            ->unique()
            ->values();

        $customsActors = $customsActorIds->isNotEmpty()
            ? User::whereIn('id', $customsActorIds)->pluck('name', 'id')
            : collect();

        $incidents = OpsIncidentEscalation::where('cargo_booking_id', $record->id)
            ->latest()
            ->get();

        return view('admin.shipments.show', [
            'role' => 'admin',
            'booking' => $record,
            'incidents' => $incidents,
            'customsActors' => $customsActors,
            'routeGeometry' => $this->routeGeometryService->buildBookingGeometryPayload($record, 'detailed'),
            'liveSnapshot' => $this->telemetryCache->buildBookingSnapshot($record, staff: true),
        ]);
    }

    public function liveTelemetry(string $booking): JsonResponse
    {
        $record = OpsCargoBooking::with([
            'shipmentLegs',
            'originHub',
            'destinationHub',
            'route.originPort',
            'route.destinationPort',
        ])->findOrFail($booking);

        return response()->json($this->telemetryCache->buildBookingSnapshot($record, staff: true));
    }
}
