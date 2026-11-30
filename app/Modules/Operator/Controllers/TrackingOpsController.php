<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Operator\Services\TrackingMilestoneService;
use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class TrackingOpsController extends Controller
{
    /**
     * Display milestone dispatch console.
     */
    public function index(Request $request)
    {
        $profile = Auth::guard('operator')->user()?->operatorProfile;

        $term = trim((string) $request->query('q', ''));
        $bookings = OpsCargoBooking::forOperatorCountry($profile)
            ->paidSettled()
            ->with(['originHub', 'destinationHub', 'route.originPort', 'route.destinationPort', 'trackingEvents' => fn ($q) => $q->latestTimeline()->take(1)])
            ->whereNotIn('cargo_status', TrackingMilestoneService::UNAVAILABLE_STATUSES)
            ->whereDoesntHave('shipmentLegs', fn ($legs) => $legs->where('status', OpsShipmentLeg::STATUS_FAILED)->orWhere('customs_status', 'CUSTOMS_HOLD'))
            ->whereDoesntHave('escrowLedger', fn ($ledger) => $ledger->whereIn('escrow_status', [
                AdmEscrowLedger::STATUS_DISPUTE_FROZEN, AdmEscrowLedger::STATUS_REFUNDED,
                AdmEscrowLedger::STATUS_PARTIAL_REFUNDED, 'PARTIALLY_REFUNDED',
            ]))
            ->when($term !== '', fn ($query) => $query->where('tracking_number', 'like', '%'.addcslashes($term, '\\%_').'%'))
            ->latest()
            ->paginate(15)->withQueryString();

        return view('operator.tracking_events.index', [
            'role' => 'operator',
            'bookings' => $bookings,
            'term' => $term,
        ]);
    }

    /**
     * Append an operational tracking milestone to a consignment.
     */
    public function addEvent(Request $request, string $id)
    {
        $event = app(TrackingMilestoneService::class)->record($request, Auth::guard('operator')->user(), $id);
        if (! $event) {
            return back()->with('error', __('This shipment is unavailable for milestone logging.'));
        }

        return back()->with('success', __('Milestone recorded for shipment :tracking.', ['tracking' => $event->cargoBooking->tracking_number]));
    }
}
