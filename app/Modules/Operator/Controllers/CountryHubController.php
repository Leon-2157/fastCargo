<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Shared\Models\AdmOperatorInvitation;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\Geo\IslandReachabilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class CountryHubController extends Controller
{
    public function proposeHub(Request $request): RedirectResponse
    {
        $user = Auth::guard('operator')->user();
        $profile = $user->operatorProfile;
        $countryCode = strtoupper((string) $profile->country_code);

        $validated = $request->validate([
            'id' => ['required', 'string', 'regex:/^[A-Za-z0-9]{4,10}$/', 'unique:ports,id'],
            'name' => ['required', 'string', 'max:150'],
            'city' => ['required', 'string', 'max:100'],
            'hub_tier' => ['required', 'in:GATEWAY,PROVINCIAL_HUB,LOCAL_HUB'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'service_radius_km' => ['required', 'numeric', 'min:5', 'max:500'],
            'parent_hub_id' => ['nullable', 'string', 'exists:ports,id'],
            'parent_sea_gateway_id' => ['nullable', 'string', 'exists:ports,id'],
            'parent_air_gateway_id' => ['nullable', 'string', 'exists:ports,id'],
            'parent_land_gateway_id' => ['nullable', 'string', 'exists:ports,id'],
        ]);

        foreach (['parent_hub_id', 'parent_sea_gateway_id', 'parent_air_gateway_id', 'parent_land_gateway_id'] as $relField) {
            $relId = $validated[$relField] ?? null;
            if ($relId && Port::where('id', $relId)->where('country_code', $countryCode)->doesntExist()) {
                return back()->withErrors([$relField => "Referenced hub {$relId} does not belong to country {$countryCode}."])->withInput();
            }
        }

        if (app(IslandReachabilityService::class)->locateCountry((float) $validated['latitude'], (float) $validated['longitude']) !== $countryCode) {
            return back()->withErrors(['latitude' => 'Choose a land location in your operating country.'])->withInput();
        }

        $hubId = strtoupper(trim($validated['id']));

        $port = Port::create([
            'id' => $hubId,
            'name' => trim($validated['name']),
            'city' => trim($validated['city']),
            'country_code' => $countryCode,
            'hub_tier' => $validated['hub_tier'],
            'parent_hub_id' => $validated['parent_hub_id'] ?? null,
            'parent_sea_gateway_id' => $validated['parent_sea_gateway_id'] ?? null,
            'parent_air_gateway_id' => $validated['parent_air_gateway_id'] ?? null,
            'parent_land_gateway_id' => $validated['parent_land_gateway_id'] ?? null,
            'latitude' => (float) $validated['latitude'],
            'longitude' => (float) $validated['longitude'],
            'service_radius_km' => (float) $validated['service_radius_km'],
            'is_active' => false,
            'approval_status' => Port::APPROVAL_PENDING,
            'proposed_by_user_id' => $user->id,
        ]);

        AuditLogService::record(
            'HUB_PROPOSED',
            'ports',
            $port->id,
            null,
            [
                'country_code' => $countryCode,
                'hub_tier' => $port->hub_tier,
                'approval_status' => Port::APPROVAL_PENDING,
            ],
            $request
        );

        return back()->with('success', "Hub proposal [{$port->id}] {$port->name} submitted for Central Admin approval.");
    }

    public function toggleActive(Request $request, string $hubId): RedirectResponse
    {
        $user = Auth::guard('operator')->user();
        $countryCode = strtoupper((string) $user->operatorProfile->country_code);

        $hub = Port::where('country_code', $countryCode)->findOrFail($hubId);

        if ($hub->approval_status !== Port::APPROVAL_APPROVED) {
            return back()->with('error', 'Pending or rejected hubs cannot be activated until approved by Central Admin.');
        }

        $before = ['is_active' => $hub->is_active];
        $nextActive = ! $hub->is_active;

        $hub->update(['is_active' => $nextActive]);

        AuditLogService::record(
            'HUB_STATUS_TOGGLED',
            'ports',
            $hub->id,
            $before,
            ['is_active' => $nextActive],
            $request
        );

        $stateLabel = $nextActive ? 'ACTIVE' : 'INACTIVE';

        return back()->with('success', "Hub [{$hub->id}] {$hub->name} updated to {$stateLabel}.");
    }

    public function proposePjh(Request $request): RedirectResponse
    {
        $user = Auth::guard('operator')->user();
        $countryCode = strtoupper((string) $user->operatorProfile->country_code);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:50'],
            'assigned_hub_id' => ['required', 'string', 'exists:ports,id'],
            'assigned_role_tier' => ['nullable', 'in:OPERATOR_DOMESTIC,OPERATOR_INTERNATIONAL'],
        ]);

        $hub = Port::where('country_code', $countryCode)->findOrFail($validated['assigned_hub_id']);
        $roleTier = $validated['assigned_role_tier'] ?? 'OPERATOR_DOMESTIC';

        $invitation = AdmOperatorInvitation::create([
            'id' => Str::uuid()->toString(),
            'name' => trim($validated['name']),
            'email' => trim($validated['email']),
            'phone' => trim($validated['phone']),
            'hub_name' => $hub->name,
            'city' => $hub->city,
            'status' => AdmOperatorInvitation::STATUS_PENDING_REVIEW,
            'assigned_scope_level' => OpsOperatorProfile::SCOPE_HUB_OPERATOR,
            'assigned_country_code' => $countryCode,
            'assigned_hub_id' => $hub->id,
            'assigned_role_tier' => $roleTier,
            'proposed_by_user_id' => $user->id,
        ]);

        AuditLogService::record(
            'PJH_PROPOSED_BY_COUNTRY_OPERATOR',
            'adm_operator_invitations',
            (string) $invitation->id,
            null,
            [
                'country_code' => $countryCode,
                'assigned_hub_id' => $hub->id,
                'email' => $invitation->email,
            ],
            $request
        );

        return back()->with('success', "Hub Officer candidate {$invitation->name} proposed for [{$hub->id}] and queued for Admin approval.");
    }
}
