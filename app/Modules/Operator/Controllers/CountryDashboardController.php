<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Operator\Services\OperatorMapService;
use App\Modules\Shared\Models\AdmOperatorInvitation;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\HubQualityScorecard;
use App\Modules\Shared\Services\Maps\BaseMapBuilder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class CountryDashboardController extends Controller
{
    public function __construct(private readonly OperatorMapService $operatorMapService) {}

    public function index(): View
    {
        $user = Auth::guard('operator')->user();
        $profile = $user->operatorProfile;
        $countryCode = strtoupper((string) ($profile?->country_code ?? 'ID'));

        $activeHubsCount = Port::where('country_code', $countryCode)->activeApproved()->count();
        $pendingHubsCount = Port::where('country_code', $countryCode)->where('approval_status', Port::APPROVAL_PENDING)->count();
        $pjhTotalCount = OpsOperatorProfile::where('scope_level', OpsOperatorProfile::SCOPE_HUB_OPERATOR)
            ->where('country_code', $countryCode)
            ->count();
        $pjhOnDutyCount = OpsOperatorProfile::where('scope_level', OpsOperatorProfile::SCOPE_HUB_OPERATOR)
            ->where('country_code', $countryCode)
            ->where('is_on_duty', true)
            ->count();

        $fallbackQueueCount = OpsCargoBooking::where('assigned_operator_id', $profile?->id)
            ->paidSettled()
            ->whereNotIn('cargo_status', BaseMapBuilder::TERMINAL_BOOKING_STATUSES)
            ->count();

        $countryActiveShipments = OpsCargoBooking::with(['shipper:id,name', 'originHub', 'destinationHub', 'route.originPort', 'route.destinationPort', 'shipmentLegs'])
            ->forOperatorCountry($profile)
            ->paidSettled()
            ->whereNotIn('cargo_status', BaseMapBuilder::TERMINAL_BOOKING_STATUSES)
            ->latest()
            ->take(10)
            ->get();

        $mapPayload = $this->operatorMapService->buildCountryRoutesPayload($user);

        $completedLegReports = OpsShipmentLeg::with(['cargoBooking', 'assignedOperator.user:id,name', 'fromHub', 'toHub'])
            ->where('status', OpsShipmentLeg::STATUS_COMPLETED)
            ->whereHas('cargoBooking', fn ($bq) => $bq->forOperatorCountry($profile)->paidSettled())
            ->where(function ($q) use ($countryCode, $profile): void {
                $q->where('assigned_operator_id', $profile?->id)
                    ->orWhereHas('fromHub', fn ($hq) => $hq->where('country_code', $countryCode))
                    ->orWhereHas('toHub', fn ($hq) => $hq->where('country_code', $countryCode));
            })
            ->latest('handed_over_at')
            ->limit(10)
            ->get();

        $pageContext = [
            'operator' => $user->name,
            'scope' => OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR,
            'country_code' => $countryCode,
            'active_hubs' => $activeHubsCount,
            'pending_hubs' => $pendingHubsCount,
            'pjh_on_duty' => $pjhOnDutyCount,
            'fallback_queue' => $fallbackQueueCount,
        ];

        $countryHubs = Port::with(['operatorProfiles' => fn ($q) => $q->where('scope_level', OpsOperatorProfile::SCOPE_HUB_OPERATOR)->with('user:id,name')])
            ->where('country_code', $countryCode)
            ->activeApproved()
            ->orderBy('hub_tier')
            ->take(8)
            ->get();

        $countryIncidents = OpsIncidentEscalation::with(['cargoBooking', 'reporterOperator.user:id,name'])
            ->whereHas('cargoBooking', fn ($q) => $q->forOperatorCountry($profile))
            ->latest()
            ->take(8)
            ->get();

        return view('operator.country.dashboard', [
            'hubQuality' => app(HubQualityScorecard::class)->summarize($countryCode),
            'role' => 'operator',
            'user' => $user,
            'profile' => $profile,
            'countryCode' => $countryCode,
            'activeHubsCount' => $activeHubsCount,
            'pendingHubsCount' => $pendingHubsCount,
            'pjhTotalCount' => $pjhTotalCount,
            'pjhOnDutyCount' => $pjhOnDutyCount,
            'fallbackQueueCount' => $fallbackQueueCount,
            'countryActiveShipments' => $countryActiveShipments,
            'completedLegReports' => $completedLegReports,
            'countryHubs' => $countryHubs,
            'countryIncidents' => $countryIncidents,
            'mapPayload' => $mapPayload,
            'pageContext' => $pageContext,
        ]);
    }

    public function routesMap(): View
    {
        $user = Auth::guard('operator')->user();
        $profile = $user->operatorProfile;

        return view('operator.country.maps.routes', [
            'role' => 'operator',
            'profile' => $profile,
            'countryCode' => strtoupper((string) ($profile?->country_code ?? 'ID')),
            'mapPayload' => $this->operatorMapService->buildCountryRoutesPayload($user),
        ]);
    }

    public function routesMapData(Request $request): JsonResponse
    {
        $user = Auth::guard('operator')->user();
        $focusId = $request->query('focus_booking_id');

        return response()->json($this->operatorMapService->buildCountryRoutesPayload($user, is_string($focusId) && $focusId !== '' ? $focusId : null));
    }

    public function hubsMap(): View
    {
        $user = Auth::guard('operator')->user();
        $profile = $user->operatorProfile;
        $countryCode = strtoupper((string) ($profile?->country_code ?? 'ID'));

        $countryCenter = BaseMapBuilder::COUNTRY_CENTERS[$countryCode]
            ?? ['lat' => -2.5489, 'lng' => 113.9213, 'zoom' => 5, 'name' => $countryCode];

        $hubs = Port::with([
            'operatorProfiles' => fn ($q) => $q->where('scope_level', OpsOperatorProfile::SCOPE_HUB_OPERATOR)->with('user:id,name,status'),
            'parentHub',
            'seaGateway',
            'airGateway',
            'landGateway',
        ])
            ->where('country_code', $countryCode)
            ->orderBy('hub_tier')
            ->orderBy('name')
            ->get();

        $gateways = Port::activeApproved()
            ->where('country_code', $countryCode)
            ->where('hub_tier', Port::TIER_GATEWAY)
            ->orderBy('name')
            ->get();

        $parentHubs = Port::activeApproved()
            ->where('country_code', $countryCode)
            ->whereIn('hub_tier', [Port::TIER_GATEWAY, Port::TIER_PROVINCIAL_HUB])
            ->orderBy('name')
            ->get();

        $pjhOperators = OpsOperatorProfile::with(['user:id,name,email,status', 'hub'])
            ->withCount([
                'cargoBookings as active_bookings_count' => fn ($q) => $q->whereNotIn('cargo_status', BaseMapBuilder::TERMINAL_BOOKING_STATUSES),
            ])
            ->where('scope_level', OpsOperatorProfile::SCOPE_HUB_OPERATOR)
            ->where('country_code', $countryCode)
            ->orderBy('assigned_hub_id')
            ->get();

        $proposedPjhs = AdmOperatorInvitation::with('assignedHub')
            ->where('proposed_by_user_id', $user->id)
            ->latest()
            ->get();

        return view('operator.country.maps.hubs', [
            'role' => 'operator',
            'profile' => $profile,
            'countryCode' => $countryCode,
            'countryCenter' => $countryCenter,
            'mapPayload' => $this->operatorMapService->buildCountryHubsPayload($user),
            'hubs' => $hubs,
            'gateways' => $gateways,
            'parentHubs' => $parentHubs,
            'pjhOperators' => $pjhOperators,
            'proposedPjhs' => $proposedPjhs,
        ]);
    }

    public function hubsMapData(): JsonResponse
    {
        $user = Auth::guard('operator')->user();

        return response()->json($this->operatorMapService->buildCountryHubsPayload($user));
    }

    public function profile(): View
    {
        $user = Auth::guard('operator')->user();
        $profile = $user->operatorProfile;

        return view('operator.country.operator_profiles.show', [
            'role' => 'operator',
            'user' => $user,
            'profile' => $profile,
            'countryCode' => strtoupper((string) ($profile?->country_code ?? 'ID')),
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = Auth::guard('operator')->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
        ]);

        $user->update($validated);

        return back()->with('success', 'Country Operator credentials updated.');
    }

    public function toggleDuty(): RedirectResponse
    {
        $user = Auth::guard('operator')->user();
        $profile = $user->operatorProfile;

        if (! $profile) {
            return back()->with('error', 'Operator profile not initialized.');
        }

        $profile->update([
            'is_on_duty' => ! $profile->is_on_duty,
        ]);

        return back()->with('success', $profile->is_on_duty ? 'Country desk marked ON DUTY.' : 'Country desk marked OFF DUTY.');
    }
}
