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
            abort(403, __('Operator profile missing.'));
        }

        $leg = OpsShipmentLeg::findOrFail($legId);
        $this->legExecution->dispatchLeg($leg, $actor);

        return back()->with('success', __('Leg #:seq (:type) dispatched; live GPS telemetry started.', [
            'seq' => $leg->sequence_order,
            'type' => __(str_replace('_', ' ', $leg->leg_type)),
        ]));
    }

    public function handover(string $legId): RedirectResponse
    {
        $actor = Auth::guard('operator')->user()?->operatorProfile;
        if (! $actor) {
            abort(403, __('Operator profile missing.'));
        }

        $leg = OpsShipmentLeg::findOrFail($legId);
        $this->legExecution->confirmHandover($leg, $actor);

        return back()->with('success', __('Leg #:seq handover confirmed and routed to next station.', [
            'seq' => $leg->sequence_order,
        ]));
    }

    public function handoverAndDispatch(string $legId): RedirectResponse
    {
        $actor = Auth::guard('operator')->user()?->operatorProfile;
        if (! $actor) {
            abort(403, __('Operator profile missing.'));
        }

        $leg = OpsShipmentLeg::findOrFail($legId);
        $nextLeg = $this->legExecution->confirmHandoverAndDispatchNext($leg, $actor);

        if ($nextLeg) {
            return back()->with('success', __('Leg #:seq handed over and Leg #:next_seq (:next_type) dispatched; live GPS telemetry started.', [
                'seq' => $leg->sequence_order,
                'next_seq' => $nextLeg->sequence_order,
                'next_type' => __(str_replace('_', ' ', $nextLeg->leg_type)),
            ]));
        }

        return back()->with('success', __('Leg #:seq handover confirmed and routed to next station.', [
            'seq' => $leg->sequence_order,
        ]));
    }
}
