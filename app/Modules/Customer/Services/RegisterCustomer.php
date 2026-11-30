<?php

namespace App\Modules\Customer\Services;

use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\UserTimezoneService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class RegisterCustomer
{
    public function register(Request $request): User
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'phone' => 'required|string|max:50',
            'password' => 'required|string|min:8|confirmed',
            'browser_timezone' => 'nullable|string|max:64|timezone',
            'timezone' => 'nullable|string|max:64|timezone',
            'privacy_consent' => 'accepted',
        ]);

        $timezone = trim((string) ($validated['timezone'] ?? $validated['browser_timezone'] ?? ''));

        $user = User::create([
            'id' => Str::uuid()->toString(),
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'password' => Hash::make($validated['password']),
            'user_type' => 'RETAIL_CUSTOMER',
            'status' => 'ACTIVE',
            'consent_accepted_at' => now(),
            'timezone' => $timezone !== '' ? $timezone : UserTimezoneService::DEFAULT_TIMEZONE,
        ]);

        $user->sendEmailVerificationNotification();

        return $user;
    }
}
