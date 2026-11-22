<?php

namespace App\Modules\Customer\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class ProfileController extends Controller
{
    /**
     * Display customer account settings and timezone profile.
     */
    public function show()
    {
        $user = Auth::guard('customer')->user();

        return view('customer.users.show', [
            'role' => 'customer',
            'user' => $user,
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
            'timezone' => 'required|string|max:50',
        ]);

        $user->update($validated);

        return back()->with('success', 'Profile and timezone updated successfully.');
    }
}
