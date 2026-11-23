<?php

namespace App\Modules\Shared\Controllers;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Services\Routing\SmartRerouteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SmartRerouteController
{
    public function __construct(private readonly SmartRerouteService $reroute) {}

    public function forIncident(Request $request, OpsIncidentEscalation $incident): RedirectResponse
    {
        $booking = $incident->cargoBooking;
        abort_unless($booking, 404);

        return $this->apply($request, $booking, 'admin');
    }

    public function forFallback(Request $request, string $booking): RedirectResponse
    {
        $profile = $request->user('operator')->operatorProfile;
        $row = OpsCargoBooking::paidSettled()->where('assigned_operator_id', $profile->id)->findOrFail($booking);

        return $this->apply($request, $row, 'operator');
    }

    private function apply(Request $request, OpsCargoBooking $booking, string $scope): RedirectResponse
    {
        $data = $request->validate([
            'excluded_hub' => ['nullable', 'string', 'exists:ports,id'],
            'excluded_route' => ['nullable', 'uuid', 'exists:routes,id'],
            'choice' => ['required', 'regex:/^[0-9a-f]{64}$/'],
            'confirm' => ['accepted'],
        ]);
        $this->reroute->apply($booking, $data['excluded_hub'] ?? null, $data['excluded_route'] ?? null, $data['choice'], $request, $scope);

        return back()->with('success', 'Alternate route applied.');
    }
}
