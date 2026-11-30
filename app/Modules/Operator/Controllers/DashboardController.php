<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Operator\Services\HubShiftHandoverService;
use App\Modules\Operator\Services\LegExecutionService;
use App\Modules\Operator\Services\OperatorMapService;
use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\HubShiftHandover;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\CockpitMapService;
use App\Modules\Shared\Services\ManifestCapacityService;
use App\Modules\Shared\Services\Maps\BaseMapBuilder;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function __construct(
        public CockpitMapService $cockpitMapService,
        private readonly OperatorMapService $operatorMapService,
    ) {}

    public function index(Request $request): View
    {
        $user = Auth::guard('operator')->user();
        $profile = $user->operatorProfile;
        $countryCode = strtoupper((string) ($profile?->country_code ?? 'ID'));

        $activeHubsCount = Port::where('country_code', $countryCode)->activeApproved()->count();
        $pendingHubsCount = Port::where('country_code', $countryCode)->where('approval_status', Port::APPROVAL_PENDING)->count();

        $activeManifestsCount = OpsManifest::query()
            ->forOperatorCountry($profile)
            ->whereIn('status', ['PREPARING', 'LOCKED_SEALED', 'SAILING'])
            ->count();

        $pendingApprovalsCount = OpsCargoBooking::query()
            ->forOperatorCountry($profile)
            ->paidSettled()
            ->where('cargo_status', 'DRAFT')
            ->count();

        $openIncidentsCount = OpsIncidentEscalation::query()
            ->where('approval_status', 'PENDING_REVIEW')
            ->whereHas('cargoBooking', fn (Builder $q) => $q->forOperatorCountry($profile))
            ->count();

        $haltedBookingStatuses = [
            OpsCargoBooking::STATUS_DELIVERED,
            OpsCargoBooking::STATUS_CANCELLED,
            OpsCargoBooking::STATUS_FAILED,
            OpsCargoBooking::STATUS_WEATHER_HOLD,
            OpsCargoBooking::STATUS_CLAIM_HOLD,
            'CUSTOMS_HOLD',
        ];
        $frozenEscrowStatuses = [
            AdmEscrowLedger::STATUS_DISPUTE_FROZEN,
            AdmEscrowLedger::STATUS_REFUNDED,
            AdmEscrowLedger::STATUS_PARTIAL_REFUNDED,
            'PARTIALLY_REFUNDED',
        ];

        $baseActiveLegsQuery = OpsShipmentLeg::query()
            ->forOperatorCountry($profile)
            ->whereIn('status', [
                OpsShipmentLeg::STATUS_PENDING,
                OpsShipmentLeg::STATUS_ASSIGNED,
                OpsShipmentLeg::STATUS_IN_TRANSIT,
                OpsShipmentLeg::STATUS_ARRIVED_HUB,
            ])
            ->whereHas('cargoBooking', function (Builder $bq) use ($haltedBookingStatuses, $frozenEscrowStatuses): void {
                $bq->paidSettled()
                    ->whereNotIn('cargo_status', $haltedBookingStatuses)
                    ->whereDoesntHave('shipmentLegs', fn (Builder $fq) => $fq->where('status', OpsShipmentLeg::STATUS_FAILED))
                    ->whereDoesntHave('shipmentLegs', fn (Builder $legs) => $legs->where('customs_status', 'CUSTOMS_HOLD')
                        ->whereNotIn('status', [OpsShipmentLeg::STATUS_COMPLETED, OpsShipmentLeg::STATUS_CANCELLED, OpsShipmentLeg::STATUS_FAILED]))
                    ->whereDoesntHave('escrowLedger', fn (Builder $eq) => $eq->whereIn('escrow_status', $frozenEscrowStatuses));
            });

        $allActiveLegs = (clone $baseActiveLegsQuery)
            ->with([
                'cargoBooking.invoices',
                'cargoBooking.escrowLedger',
                'cargoBooking.shipmentLegs',
                'cargoBooking.shipper:id,name',
                'fromHub',
                'toHub',
                'manifest',
            ])
            ->orderByRaw("CASE WHEN sla_status = 'BREACHED' THEN 0 WHEN sla_status = 'WARNING' THEN 1 WHEN status = 'ARRIVED_HUB' THEN 2 WHEN status = 'IN_TRANSIT' THEN 3 ELSE 4 END")
            ->orderBy('sequence_order')
            ->orderBy('created_at')
            ->get();

        $legExecService = app(LegExecutionService::class);

        $priorUnfinishedMap = [];
        $canDispatchMap = [];
        foreach ($allActiveLegs as $activeLeg) {
            $bookingLegs = $activeLeg->cargoBooking?->shipmentLegs ?? collect();
            $priorUnfinished = $bookingLegs
                ->where('sequence_order', '<', $activeLeg->sequence_order)
                ->contains(fn (OpsShipmentLeg $prev): bool => ! in_array($prev->status, [
                    OpsShipmentLeg::STATUS_HANDED_OVER,
                    OpsShipmentLeg::STATUS_COMPLETED,
                ], true));
            $priorUnfinishedMap[$activeLeg->id] = $priorUnfinished;
            $canDispatchMap[$activeLeg->id] = $profile !== null
                && $activeLeg->cargoBooking?->hasPickupOrLegacyProgress()
                && ! $priorUnfinished
                && in_array($activeLeg->status, [OpsShipmentLeg::STATUS_PENDING, OpsShipmentLeg::STATUS_ASSIGNED], true)
                && $legExecService->canDispatchLeg($activeLeg, $profile);
        }

        $queueReadyCount = $allActiveLegs->filter(
            fn (OpsShipmentLeg $leg): bool => ! empty($canDispatchMap[$leg->id])
        )->count();
        $queueTransitCount = $allActiveLegs->where('status', OpsShipmentLeg::STATUS_IN_TRANSIT)->count();
        $queueArrivedCount = $allActiveLegs->where('status', OpsShipmentLeg::STATUS_ARRIVED_HUB)->count();

        $readyDispatchCount = $queueReadyCount;
        $arrivedOrEpodCount = $allActiveLegs->filter(
            fn (OpsShipmentLeg $leg): bool => $leg->status === OpsShipmentLeg::STATUS_ARRIVED_HUB
                || ($leg->leg_type === OpsShipmentLeg::TYPE_LAST_MILE && $leg->status === OpsShipmentLeg::STATUS_IN_TRANSIT)
        )->count();
        $pendingActionsCount = $readyDispatchCount + $arrivedOrEpodCount;

        $slaAlerts = (clone $baseActiveLegsQuery)
            ->with(['cargoBooking', 'fromHub', 'toHub'])
            ->whereNull('sla_paused_at')
            ->whereIn('sla_status', ['WARNING', 'BREACHED'])
            ->orderByRaw("CASE WHEN sla_status = 'BREACHED' THEN 0 ELSE 1 END")
            ->orderBy('sla_due_at')
            ->get();

        $recentManifests = OpsManifest::with(['originPort', 'destinationPort'])
            ->forOperatorCountry($profile)
            ->latest()
            ->take(6)
            ->get();

        $preparingManifests = OpsManifest::forOperatorCountry($profile)
            ->where('status', OpsManifest::STATUS_PREPARING)
            ->whereHas('originPort', fn (Builder $hub) => $hub->where('country_code', $countryCode))
            ->where(fn (Builder $query) => $query->whereNull('cut_off_at')->orWhere('cut_off_at', '>', now()))
            ->orderByDesc('created_at')
            ->get(['id', 'manifest_number', 'origin_port_id', 'destination_port_id', 'transport_mode', 'segregation_type']);

        $stationLegs = $allActiveLegs->sortBy(function (OpsShipmentLeg $leg) use ($canDispatchMap): array {
            $slaRank = match ($leg->sla_status ?? 'ON_TRACK') {
                'BREACHED' => 0,
                'WARNING' => 1,
                default => 2,
            };
            $statusRank = match (true) {
                $leg->status === OpsShipmentLeg::STATUS_ARRIVED_HUB => 0,
                $leg->status === OpsShipmentLeg::STATUS_IN_TRANSIT => 1,
                ! empty($canDispatchMap[$leg->id]) => 2,
                default => 3,
            };

            return [$slaRank, $statusRank, (int) $leg->sequence_order];
        })->take(60)->values();

        $completedLegReports = OpsShipmentLeg::with(['cargoBooking', 'assignedOperator.user:id,name', 'fromHub', 'toHub'])
            ->forOperatorCountry($profile)
            ->whereHas('cargoBooking', fn (Builder $bq): Builder => $bq->paidSettled())
            ->where('status', OpsShipmentLeg::STATUS_COMPLETED)
            ->latest('handed_over_at')
            ->limit(10)
            ->get();

        $etaChecks = OpsCargoBooking::forOperatorCountry($profile)->needsEtaCheck()
            ->with('shipmentLegs.manifest')
            ->oldest()->orderBy('id')
            ->paginate(12, pageName: 'eta_page')->withQueryString();

        $mapPayload = $this->cockpitMapService->buildOperatorPayload($user);
        $upcomingDepartures = app(ManifestCapacityService::class)->upcoming(country: $countryCode);

        $handoverService = app(HubShiftHandoverService::class);
        $dutyMetrics = $handoverService->snapshotForCountry($countryCode);
        $handoverHistory = HubShiftHandover::with('author:id,name')
            ->whereIn('hub_id', Port::where('country_code', $countryCode)->select('id'))
            ->latest('shift_ended_at')->take(10)->get();

        $pageContext = [
            'operator' => $user->name,
            'scope' => OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR,
            'country_code' => $countryCode,
            'active_hubs' => $activeHubsCount,
            'pending_hubs' => $pendingHubsCount,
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

        return view('operator.dashboard.index', compact(
            'user',
            'profile',
            'countryCode',
            'activeHubsCount',
            'pendingHubsCount',
            'activeManifestsCount',
            'pendingApprovalsCount',
            'openIncidentsCount',
            'readyDispatchCount',
            'pendingActionsCount',
            'queueReadyCount',
            'queueTransitCount',
            'queueArrivedCount',
            'slaAlerts',
            'recentManifests',
            'preparingManifests',
            'upcomingDepartures',
            'stationLegs',
            'etaChecks',
            'completedLegReports',
            'dutyMetrics',
            'handoverHistory',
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

    public function routesMap(): View
    {
        $user = Auth::guard('operator')->user();
        $profile = $user->operatorProfile;

        return view('operator.maps.routes', [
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

        $hubs = Port::with(['parentHub', 'seaGateway', 'airGateway', 'landGateway'])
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

        return view('operator.maps.hubs', [
            'role' => 'operator',
            'profile' => $profile,
            'countryCode' => $countryCode,
            'countryCenter' => $countryCenter,
            'mapPayload' => $this->operatorMapService->buildCountryHubsPayload($user),
            'hubs' => $hubs,
            'gateways' => $gateways,
            'parentHubs' => $parentHubs,
        ]);
    }

    public function hubsMapData(): JsonResponse
    {
        $user = Auth::guard('operator')->user();

        return response()->json($this->operatorMapService->buildCountryHubsPayload($user));
    }
}
