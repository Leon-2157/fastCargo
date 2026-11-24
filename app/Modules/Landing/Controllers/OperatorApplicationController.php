<?php

namespace App\Modules\Landing\Controllers;

use App\Modules\Shared\Models\AdmOperatorInvitation;
use App\Modules\Shared\Services\CountryDirectoryService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;

class OperatorApplicationController extends Controller
{
    // Queue public operator hub applications for administrative compliance review.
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

        AdmOperatorInvitation::create([
            'id' => Str::uuid()->toString(),
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'hub_name' => $validated['hub_name'],
            'city' => $validated['city'],
            'assigned_country_code' => $country,
            'status' => 'PENDING_REVIEW',
            'assigned_role_tier' => 'OPERATOR_DOMESTIC',
        ]);

        return redirect()->to(url('/#operator-apply'))
            ->with('success', 'Application submitted successfully. Our Compliance team will review your credentials and deliver your registration token via email.');
    }
}
