<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Operator\Services\LegExecutionService;
use App\Modules\Shared\Models\OpsShipmentLeg;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class LegDispatchController extends Controller
{
    public function __construct(private readonly LegExecutionService $legExecution) {}

    public function dispatch(string $legId): RedirectResponse
    {
        $actor = Auth::guard('operator')->user()?->operatorProfile;
        if (! $actor) {
            abort(403, 'Operator profile missing.');
        }

        $leg = OpsShipmentLeg::findOrFail($legId);
        $this->legExecution->dispatchLeg($leg, $actor);

        return back()->with('success', "Leg #{$leg->sequence_order} ({$leg->leg_type}) dispatched; live GPS telemetry started.");
    }

    public function handover(string $legId): RedirectResponse
    {
        $actor = Auth::guard('operator')->user()?->operatorProfile;
        if (! $actor) {
            abort(403, 'Operator profile missing.');
        }

        $leg = OpsShipmentLeg::findOrFail($legId);
        $this->legExecution->confirmHandover($leg, $actor);

        return back()->with('success', "Leg #{$leg->sequence_order} handover confirmed and routed to next station.");
    }
}
