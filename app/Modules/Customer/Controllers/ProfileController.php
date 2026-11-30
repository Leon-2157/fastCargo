<?php

namespace App\Modules\Customer\Controllers;

use App\Modules\Shared\Models\CustomerCreditLedger;
use App\Modules\Shared\Services\ProfilePasswordService;
use App\Modules\Shared\Services\UserTimezoneService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class ProfileController extends Controller
{
    public function updatePassword(Request $request, ProfilePasswordService $passwords): RedirectResponse
    {
        return $passwords->update($request, 'customer');
    }

    /**
     * Display customer account settings and timezone profile.
     */
    public function show()
    {
        $user = Auth::guard('customer')->user();
        $creditLedgers = CustomerCreditLedger::where('user_id', $user->id)
            ->latest()
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        return view('customer.users.show', [
            'role' => 'customer',
            'user' => $user,
            'creditLedgers' => $creditLedgers,
        ]);
    }

    /**
     * Update customer profile and preferences.
     */
    public function update(Request $request)
    {
        $user = Auth::guard('customer')->user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:50',
            'timezone' => ['required', 'string', 'timezone'],
        ]);

        $validated['timezone'] = trim((string) ($validated['timezone'] ?? UserTimezoneService::DEFAULT_TIMEZONE));
        $user->update($validated);

        return back()->with('success', __('Profile and timezone updated successfully.'));
    }
}
