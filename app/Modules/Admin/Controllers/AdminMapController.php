<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Admin\Services\AdminMapService;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\Port;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class AdminMapController extends Controller
{
    public function __construct(private readonly AdminMapService $adminMapService) {}

    public function routes(): View
    {
        $mapPayload = $this->adminMapService->buildRoutesCargoPayload();

        return view('admin.maps.routes', [
            'role' => 'admin',
            'mapPayload' => $mapPayload,
        ]);
    }

    public function routesData(Request $request): JsonResponse
    {
        $focusId = $request->query('focus_booking_id');

        return response()->json($this->adminMapService->buildRoutesCargoPayload(is_string($focusId) && $focusId !== '' ? $focusId : null));
    }

    public function network(Request $request): View
    {
        $selectedCountry = $request->filled('country')
            ? strtoupper(trim((string) $request->query('country')))
            : null;

        $mapPayload = $this->adminMapService->buildNetworkOverviewPayload($selectedCountry);

        $pendingHubs = Port::with(['proposedBy:id,name,email', 'parentHub:id,name', 'seaGateway:id,name', 'airGateway:id,name', 'landGateway:id,name'])
            ->where('approval_status', Port::APPROVAL_PENDING)
            ->latest()
            ->get();

        $allHubs = Port::with(['operatorProfiles' => fn ($q) => $q->where('scope_level', OpsOperatorProfile::SCOPE_HUB_OPERATOR)->with('user:id,name,status')])
            ->when($selectedCountry, fn ($q) => $q->where('country_code', $selectedCountry))
            ->orderBy('country_code')
            ->orderBy('hub_tier')
            ->orderBy('name')
            ->get();

        $countryOperators = OpsOperatorProfile::with('user:id,name,email,status')
            ->where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)
            ->orderBy('country_code')
            ->get();

        return view('admin.maps.network', [
            'role' => 'admin',
            'selectedCountry' => $selectedCountry,
            'mapPayload' => $mapPayload,
            'pendingHubs' => $pendingHubs,
            'allHubs' => $allHubs,
            'countryOperators' => $countryOperators,
        ]);
    }

    public function networkData(Request $request): JsonResponse
    {
        $selectedCountry = $request->filled('country')
            ? strtoupper(trim((string) $request->query('country')))
            : null;

        return response()->json($this->adminMapService->buildNetworkOverviewPayload($selectedCountry));
    }
}
