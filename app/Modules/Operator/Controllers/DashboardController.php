<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Operator\Services\HubShiftHandoverService;
use App\Modules\Shared\Models\HubShiftHandover;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Services\CockpitMapService;
use App\Modules\Shared\Services\ManifestCapacityService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function __construct(public CockpitMapService $cockpitMapService) {}

    public function entry(Request $request): View|RedirectResponse
    {
        $profile = Auth::guard('operator')->user()?->operatorProfile;

        if ($profile?->isCountryOperator()) {
            return redirect()->route('operator.country.dashboard');
        }

        if (! $profile) {
            abort(403, 'Operator profile is not configured.');
        }

        return $this->index($request);
    }

    public function index(Request $request): View
    {
        $user = Auth::guard('operator')->user();
        $profile = $user->operatorProfile()->with('hub')->first();
        $profileId = $profile?->id;

        $activeManifestsCount = OpsManifest::query()
            ->forOperatorHub($profile)
            ->whereIn('status', ['PREPARING', 'LOCKED_SEALED', 'SAILING'])
            ->count();

        $pendingApprovalsCount = OpsCargoBooking::query()
            ->forOperatorHub($profile)
            ->paidSettled()
            ->where('cargo_status', 'DRAFT')
            ->count();

        $openIncidentsCount = OpsIncidentEscalation::query()
            ->where('approval_status', 'PENDING_REVIEW')
            ->when($profileId, fn (Builder $q) => $q->where('reporter_operator_id', $profileId))
            ->count();

        $assignedHub = $profile?->hub;

        $recentManifests = OpsManifest::with(['originPort', 'destinationPort'])
            ->forOperatorHub($profile)
            ->latest()
            ->take(5)
            ->get();

        $preparingManifests = OpsManifest::forOperatorHub($profile)
            ->where('status', OpsManifest::STATUS_PREPARING)
            ->orderByDesc('created_at')
            ->get(['id', 'manifest_number', 'origin_port_id', 'destination_port_id']);

        $mapPayload = $this->cockpitMapService->buildOperatorPayload($user);

        $stationLegs = OpsShipmentLeg::with(['cargoBooking.invoices', 'cargoBooking.shipper:id,name', 'fromHub', 'toHub'])
            ->forHubStation($profile)
            ->whereHas('cargoBooking', fn (Builder $bq): Builder => $bq->paidSettled())
            ->where('status', '!=', OpsShipmentLeg::STATUS_COMPLETED)
            ->orderBy('sequence_order')
            ->limit(15)
            ->get();

        $completedLegReports = OpsShipmentLeg::with(['cargoBooking', 'assignedOperator.user:id,name', 'fromHub', 'toHub'])
            ->forHubStation($profile)
            ->whereHas('cargoBooking', fn (Builder $bq): Builder => $bq->paidSettled())
            ->where('status', OpsShipmentLeg::STATUS_COMPLETED)
            ->latest('handed_over_at')
            ->limit(10)
            ->get();

        $pageContext = [
            'operator' => $user->name,
            'hub_id' => $profile->assigned_hub_id ?? 'IDJKT',
            'hub_name' => $assignedHub->name ?? 'Tanjung Priok',
            'active_manifests' => $activeManifestsCount,
            'pending_approvals' => $pendingApprovalsCount,
            'open_incidents' => $openIncidentsCount,
            'on_duty' => $profile ? $profile->is_on_duty : true,
            'recent_manifests' => $recentManifests->map(fn (OpsManifest $m): array => [
                'manifest_number' => $m->manifest_number,
                'status' => $m->status,
                'vessel' => $m->vessel_or_vehicle_name,
                'corridor' => ($m->originPort->id ?? '').'->'.($m->destinationPort->id ?? ''),
            ])->all(),
        ];

        $upcomingDepartures = $profile?->assigned_hub_id ? app(ManifestCapacityService::class)->upcoming(hub: $profile->assigned_hub_id) : [];

        $hub = $profile?->assigned_hub_id;
        $dutyMetrics = $hub ? app(HubShiftHandoverService::class)->snapshot($hub) : [];
        $lastHandover = $hub ? HubShiftHandover::where('hub_id', $hub)->latest('shift_ended_at')->first() : null;

        return view('operator.dashboard.index', compact(
            'user',
            'profile',
            'assignedHub',
            'activeManifestsCount',
            'pendingApprovalsCount',
            'openIncidentsCount',
            'recentManifests',
            'upcomingDepartures',
            'lastHandover',
            'dutyMetrics',
            'preparingManifests',
            'stationLegs',
            'completedLegReports',
            'mapPayload',
            'pageContext'
        ))->with('role', 'operator');
    }

    public function mapData(Request $request): JsonResponse
    {
        $user = Auth::guard('operator')->user();
        $focusId = $request->query('focus_booking_id');

        return response()->json($this->cockpitMapService->buildOperatorPayload($user, is_string($focusId) && $focusId !== '' ? $focusId : null));
    }
}
