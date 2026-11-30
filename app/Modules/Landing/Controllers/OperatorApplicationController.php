<?php

namespace App\Modules\Landing\Controllers;

use App\Modules\Shared\Models\AdmOperatorInvitation;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Services\CountryDirectoryService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;

class OperatorApplicationController extends Controller
{
    // Queue public Country Operator applications for administrative compliance review (strictly 1 account per country).
    public function store(Request $request, CountryDirectoryService $directory)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'required|string|max:50',
            'hub_name' => 'required|string|max:255',
            'city' => 'required|string|max:255',
            'country_code' => 'nullable|alpha:ascii|size:2',
        ]);

        $segments = explode(',', $validated['city']);
        $parsed = $directory->matchCountryQuery((string) end($segments));
        $country = $parsed['iso_a2'] ?? $directory->code($validated['country_code'] ?? null);

        if (! $country) {
            return redirect()->to(url('/#operator-apply'))
                ->withErrors(['city' => __('Please choose a valid operating country from the city/country selector.')])
                ->withInput();
        }

        $country = strtoupper($country);
        $countryName = $directory->countryName($country);

        if (OpsOperatorProfile::where('country_code', $country)->exists()) {
            return redirect()->to(url('/#operator-apply'))
                ->withErrors([
                    'city' => __(':country already has a registered National Operator. New applications are only accepted if Admin deletes the existing account.', ['country' => $countryName]),
                ])
                ->withInput();
        }

        $hasActiveInvite = AdmOperatorInvitation::query()
            ->where('assigned_country_code', $country)
            ->where('status', AdmOperatorInvitation::STATUS_INVITATION_SENT)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();

        if ($hasActiveInvite) {
            return redirect()->to(url('/#operator-apply'))
                ->withErrors([
                    'city' => __('An approved National Operator onboarding invitation is already active for :country.', ['country' => $countryName]),
                ])
                ->withInput();
        }

        AdmOperatorInvitation::create([
            'id' => Str::uuid()->toString(),
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'hub_name' => $validated['hub_name'],
            'city' => $validated['city'],
            'assigned_scope_level' => OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR,
            'assigned_country_code' => $country,
            'assigned_hub_id' => null,
            'status' => AdmOperatorInvitation::STATUS_PENDING_REVIEW,
            'assigned_role_tier' => 'OPERATOR_INTERNATIONAL',
        ]);

        return redirect()->to(url('/#operator-apply'))
            ->with('success', __('Application submitted successfully. Our Compliance team will review your credentials and deliver your registration token via email.'));
    }
}
