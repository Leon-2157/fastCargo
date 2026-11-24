<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Operator\Services\HubShiftHandoverService;
use App\Modules\Operator\Services\OperatorAssignmentService;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Services\ProfilePasswordService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ProfileController extends Controller
{
    public function updatePassword(Request $request, ProfilePasswordService $passwords): RedirectResponse
    {
        return $passwords->update($request, 'operator');
    }

    /**
     * Display operator profile & hub duty status.
     */
    public function show(HubShiftHandoverService $handover)
    {
        $user = Auth::guard('operator')->user();
        $profile = $user->operatorProfile;

        return view('operator.operator_profiles.show', [
            'role' => 'operator',
            'user' => $user,
            'profile' => $profile,
            'dutyMetrics' => $profile?->assigned_hub_id ? $handover->snapshot($profile->assigned_hub_id) : [],
        ]);
    }

    /**
     * Update operator contact details.
     */
    public function update(Request $request)
    {
        $user = Auth::guard('operator')->user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:50',
        ]);

        $user->update($validated);

        return back()->with('success', 'Profile credentials updated.');
    }

    /**
     * Toggle terminal duty status.
     */
    public function toggleDuty(Request $request, HubShiftHandoverService $handover)
    {
        $user = Auth::guard('operator')->user();
        $profile = $user->operatorProfile;

        if ($profile) {
            $data = $request->validate([
                'duty_target' => 'nullable|in:on,off',
                'handover_notes' => 'nullable|string|max:3000',
            ]);
            [$nextDuty, $transferredCount] = DB::transaction(function () use ($profile, $data, $handover): array {
                $locked = OpsOperatorProfile::lockForUpdate()->findOrFail($profile->id);
                $next = isset($data['duty_target']) ? $data['duty_target'] === 'on' : ! $locked->is_on_duty;
                if ($locked->is_on_duty && ! $next && $locked->isHubOperator() && $locked->assigned_hub_id) {
                    $handover->record($locked, $data['handover_notes'] ?? null);
                }
                $locked->update(['is_on_duty' => $next]);

                $transferred = $next && $locked->isHubOperator()
                    ? app(OperatorAssignmentService::class)->transferFallbackWorkToHubOperator($locked)
                    : 0;

                return [$next, $transferred];
            }, 3);

            $msg = $nextDuty
                ? ($transferredCount > 0
                    ? "You are now marked ON DUTY ({$transferredCount} pending fallback shipments transferred to your station)."
                    : 'You are now marked ON DUTY.')
                : 'You are now marked OFF DUTY.';

            return back()->with('success', $msg);
        }

        return back()->with('error', 'Operator profile not initialized.');
    }
}
