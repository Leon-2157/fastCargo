<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Operator\Services\HubShiftHandoverService;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\HubQualityScorecard;
use App\Modules\Shared\Services\ProfilePasswordService;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProfileController extends Controller
{
    public function updatePassword(Request $request, ProfilePasswordService $passwords): RedirectResponse
    {
        return $passwords->update($request, 'operator');
    }

    /**
     * Display Country Operator profile & duty status.
     */
    public function show(HubShiftHandoverService $handover)
    {
        $user = Auth::guard('operator')->user();
        $profile = $user->operatorProfile;
        $countryCode = strtoupper((string) ($profile?->country_code ?? 'ID'));
        $activeHubsCount = Port::where('country_code', $countryCode)->activeApproved()->count();
        $scores = app(HubQualityScorecard::class)->summarize($countryCode);
        $ratingsCount = (int) $scores->sum('ratings');

        return view('operator.operator_profiles.show', [
            'role' => 'operator',
            'user' => $user,
            'profile' => $profile,
            'countryCode' => $countryCode,
            'activeHubsCount' => $activeHubsCount,
            'dutyMetrics' => $handover->snapshotForCountry($countryCode),
            'ratingScore' => $ratingsCount ? $scores->sum(fn ($score) => $score->score * $score->ratings) / $ratingsCount : null,
        ]);
    }

    /**
     * Update Country Operator contact details or settlement bank payout account.
     */
    public function update(Request $request)
    {
        $user = Auth::guard('operator')->user();

        if ($request->input('section') === 'payout_account') {
            $profile = $user?->operatorProfile;
            if (! $profile) {
                return back()->with('error', __('Operator profile not initialized.'));
            }

            $validated = $request->validate([
                'bank_name' => ['required', 'string', 'max:100'],
                'bank_account_number' => ['required', 'string', 'max:50', 'regex:/^\d(?:[ -]?\d){4,49}$/D'],
                'bank_account_name' => ['required', 'string', 'max:100'],
            ]);

            $formatted = OpsOperatorProfile::formatPayoutAccount(
                $validated['bank_name'],
                $validated['bank_account_number'],
                $validated['bank_account_name']
            );

            if (mb_strlen($formatted) > 120) {
                return back()->withErrors([
                    'bank_account_name' => __('Combined bank payout details must not exceed 120 characters.'),
                ])->withInput();
            }

            DB::transaction(function () use ($profile, $formatted, $request, $user): void {
                $locked = OpsOperatorProfile::lockForUpdate()->findOrFail($profile->id);
                $beforeMasked = $locked->maskedPayoutAccount();
                $locked->update(['payout_account' => $formatted]);

                AuditLogService::record(
                    'OPERATOR_PAYOUT_ACCOUNT_UPDATED',
                    'ops_operator_profiles',
                    (string) $locked->id,
                    ['payout_account_masked' => $beforeMasked],
                    ['payout_account_masked' => $locked->maskedPayoutAccount()],
                    $request,
                    $user,
                    'OPERATOR'
                );
            }, 3);

            return back()->with('success', __('Bank payout account updated successfully.'));
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:50',
            'recovery_email' => 'nullable|email|max:255',
            'timezone' => 'sometimes|required|timezone',
        ]);

        DB::transaction(function () use ($user, $request, $validated): void {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            $before = $locked->only(array_keys($validated));
            $locked->update($validated);
            if ($locked->wasChanged()) {
                AuditLogService::record('OPERATOR_PROFILE_UPDATED', 'User', $locked->id, $before, $validated, $request, $user, 'OPERATOR');
            }
        }, 3);

        return back()->with('success', __('Country Operator credentials updated.'));
    }

    /**
     * Toggle Country Desk duty status and record shift handover snapshot when stepping off duty.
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
            [$nextDuty, $handoverRecord] = DB::transaction(function () use ($profile, $data, $handover): array {
                $locked = OpsOperatorProfile::lockForUpdate()->findOrFail($profile->id);
                $next = isset($data['duty_target']) ? $data['duty_target'] === 'on' : ! $locked->is_on_duty;
                $handoverRecord = $locked->is_on_duty && ! $next
                    ? $handover->recordForCountry($locked, $data['handover_notes'] ?? null)
                    : null;
                $locked->update(['is_on_duty' => $next]);

                return [$next, $handoverRecord];
            }, 3);
            if ($handoverRecord) {
                User::where('user_type', 'ADMIN_USER')->where('status', 'ACTIVE')->each(function (User $admin) use ($profile): void {
                    try {
                        $admin->notify(new ShipmentStatusNotification(
                            '', 'SHIFT_HANDOVER', __('Operator shift handover', [], $admin->locale),
                            __('The :country desk is off duty. New bookings will be queued for the next shift.', ['country' => $profile->country_code], $admin->locale),
                            route('admin.dashboard', absolute: false)
                        ));
                    } catch (Throwable $error) {
                        Log::warning('Shift handover notification failed', ['error' => $error->getMessage()]);
                    }
                });
            }

            return back()->with('success', __($nextDuty
                ? 'Country desk marked ON DUTY.'
                : 'Country desk marked OFF DUTY. Your country remains serviceable; new customer bookings will queue for the next shift.'));
        }

        return back()->with('error', __('Operator profile not initialized.'));
    }
}
