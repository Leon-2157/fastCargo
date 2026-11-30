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

        $countryCodes = OpsOperatorProfile::whereNotNull('country_code')
            ->pluck('country_code')
            ->merge(Port::whereNotNull('country_code')->pluck('country_code'))
            ->map(fn ($c): string => strtoupper(trim((string) $c)))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        $approvedByCountry = Port::where('approval_status', Port::APPROVAL_APPROVED)
            ->orderBy('name')
            ->get()
            ->groupBy(fn (Port $p): string => strtoupper((string) $p->country_code));

        $pendingHubs = Port::with(['proposedBy:id,name,email', 'parentHub:id,name', 'seaGateway:id,name', 'airGateway:id,name', 'landGateway:id,name'])
            ->where('approval_status', Port::APPROVAL_PENDING)
            ->when($selectedCountry, fn ($q) => $q->where('country_code', $selectedCountry))
            ->latest()
            ->get();

        $allHubs = Port::query()
            ->when($selectedCountry, fn ($q) => $q->where('country_code', $selectedCountry))
            ->orderBy('country_code')
            ->orderBy('hub_tier')
            ->orderBy('name')
            ->get();

        $countryOperators = OpsOperatorProfile::with('user:id,name,email,status')
            ->when($selectedCountry, fn ($q) => $q->where('country_code', $selectedCountry))
            ->orderBy('country_code')
            ->get();

        return view('admin.maps.network', [
            'role' => 'admin',
            'selectedCountry' => $selectedCountry,
            'mapPayload' => $mapPayload,
            'countryCodes' => $countryCodes,
            'approvedByCountry' => $approvedByCountry,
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
