<?php

namespace App\Modules\Api\Controllers;

use App\Modules\Api\ShipmentAccess;
use App\Modules\Operator\Services\TrackingMilestoneService;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Services\ShipmentEta;
use Illuminate\Http\Request;

class TrackingController
{
    public function index(Request $request, string $id)
    {
        $user = $request->user();
        $booking = ShipmentAccess::visible($user)->findOrFail($id);
        $staff = $user->isAdmin() || $user->isOperator();
        $events = $booking->trackingEvents();
        if ($staff) {
            $events->with(['actor:id,name', 'operator.user:id,name']);
        }

        return [
            'data' => $events->get()->map(fn (OpsTrackingEvent $event): array => $event->timelineData($staff)),
            'pickup' => $booking->pickupSummary(),
            'departure' => $booking->departureSummary(),
            'arrival' => ShipmentEta::summary($booking) + [
                'needs_eta_check' => $booking->needsEtaCheck(),
                'actual_arrival_at' => $booking->epod?->confirmed_at,
            ],
            'carrier_id' => $booking->carrier_id,
            'carrier_name' => $booking->carrier?->name,
        ];
    }

    public function store(Request $request, string $id, TrackingMilestoneService $service)
    {
        abort_unless($request->user()->isOperator(), 403);
        $event = $service->record($request, $request->user(), $id);
        abort_unless($event, 422, 'This shipment is unavailable for milestone logging.');

        return response()->json(['data' => $event->timelineData(staff: true)], 201);
    }
}
