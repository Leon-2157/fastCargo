<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class FleetTelemetryController extends Controller
{
    /**
     * Display live fleet AIS and vehicle telemetry map.
     */
    public function index()
    {
        $profile = Auth::guard('operator')->user()?->operatorProfile;

        $activeManifests = OpsManifest::forOperatorHub($profile)
            ->with(['originPort', 'destinationPort', 'items'])
            ->whereIn('status', ['LOCKED_SEALED', 'SAILING', 'ARRIVED'])
            ->get();

        $activeBookings = OpsCargoBooking::forOperatorHub($profile)
            ->paidSettled()
            ->with(['originHub', 'destinationHub', 'route.originPort', 'route.destinationPort', 'trackingEvents' => fn ($q) => $q->latest('event_timestamp')->take(1)])
            ->whereIn('cargo_status', ['GATE_IN', 'CUSTOMS_INSPECTION', 'SAILING', 'IN_TRANSIT'])
            ->get();

        return view('operator.fleet_telemetry.index', [
            'role' => 'operator',
            'activeManifests' => $activeManifests,
            'activeBookings' => $activeBookings,
        ]);
    }
}
