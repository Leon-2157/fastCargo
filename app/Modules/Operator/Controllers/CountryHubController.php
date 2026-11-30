<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Admin\Services\CorridorCacheService;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\HubInput;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CountryHubController extends Controller
{
    public function __construct(private readonly CorridorCacheService $cache) {}

    public function proposeHub(Request $request): RedirectResponse
    {
        $user = Auth::guard('operator')->user();
        $profile = $user->operatorProfile;
        $countryCode = strtoupper((string) $profile->country_code);
        $validated = app(HubInput::class)->validate($request, $countryCode);
        $hubId = $validated['id'];

        $port = Port::create([
            'id' => $hubId,
            'name' => trim($validated['name']),
            'city' => trim($validated['city']),
            'country_code' => $countryCode,
            'hub_tier' => $validated['hub_tier'],
            'port_type' => $validated['port_type'] ?? 'SEAPORT',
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
                'port_type' => $port->port_type,
                'approval_status' => Port::APPROVAL_PENDING,
            ],
            $request,
            $user,
            'OPERATOR'
        );
        User::where('user_type', 'ADMIN_USER')->where('status', 'ACTIVE')->each(function (User $admin) use ($port): void {
            try {
                $admin->notify(new ShipmentStatusNotification(
                    '', 'PENDING', __('New hub proposal', [], $admin->locale),
                    __('Review the proposal for hub :hub.', ['hub' => $port->name], $admin->locale),
                    route('admin.maps.network', ['country' => $port->country_code], false)
                ));
            } catch (Throwable $error) {
                Log::warning('Hub proposal notification failed', ['hub_id' => $port->id, 'error' => $error->getMessage()]);
            }
        });

        return back()->with('success', __('Hub :hub submitted for approval.', ['hub' => $port->name]));
    }

    public function toggleActive(Request $request, string $hubId): RedirectResponse
    {
        $user = Auth::guard('operator')->user();
        $countryCode = strtoupper((string) $user->operatorProfile->country_code);

        return DB::transaction(function () use ($request, $user, $countryCode, $hubId): RedirectResponse {
            $hub = Port::where('country_code', $countryCode)->lockForUpdate()->findOrFail($hubId);
            if ($hub->approval_status !== Port::APPROVAL_APPROVED) {
                return back()->with('error', __('Only approved hubs can be activated.'));
            }
            if ($hub->is_active && ($reason = $hub->deactivationBlockReason())) {
                return back()->with('error', __($reason));
            }

            $previous = $hub->is_active;
            $hub->update(['is_active' => ! $previous]);
            AuditLogService::record(
                'HUB_STATUS_TOGGLED', 'ports', $hub->id, ['is_active' => $previous],
                ['is_active' => $hub->is_active], $request, $user, 'OPERATOR'
            );
            DB::afterCommit(fn () => $this->cache->forgetAll());

            return back()->with('success', __($hub->is_active ? 'Hub :hub activated.' : 'Hub :hub deactivated.', [
                'hub' => $hub->name,
            ]));
        }, 3);
    }
}
