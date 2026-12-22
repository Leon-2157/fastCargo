<?php

namespace App\Modules\Operator\Controllers;

use App\Events\FleetLocationUpdated;
use App\Jobs\DispatchLegTelemetryJob;
use App\Modules\Operator\Services\DepartureForecast;
use App\Modules\Operator\Services\LegExecutionService;
use App\Modules\Operator\Services\Legs\LegAuthorizationGuard;
use App\Modules\Operator\Services\Legs\LegTransitionCoordinator;
use App\Modules\Operator\Services\ManifestSchedule;
use App\Modules\Operator\Services\ManifestSealService;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsFleetTelemetry;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsManifestItem;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\CustomsDocumentVault;
use App\Modules\Shared\Services\EscrowSettlementService;
use App\Modules\Shared\Services\Geo\IslandReachabilityService;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\Services\ManifestCapacityService;
use App\Modules\Shared\Services\ShipmentEta;
use App\Modules\Shared\Services\ShipmentGps;
use App\Modules\Shared\Services\UserTimezoneService;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class ManifestController extends Controller
{
    public function __construct(
        private readonly EscrowSettlementService $escrowService,
        private readonly ManifestCapacityService $capacity,
        private readonly UserTimezoneService $timezone,
        private readonly IslandReachabilityService $reachability,
        private readonly LegTransitionCoordinator $coordinator,
        private readonly LegAuthorizationGuard $guard,
        private readonly LegExecutionService $legExecution,
        private readonly LiveTelemetryCacheService $telemetryCache,
    ) {}

    public function index(Request $request)
    {
        $profile = Auth::guard('operator')->user()?->operatorProfile;
        $scopedManifests = OpsManifest::forOperatorCountry($profile);

        $query = (clone $scopedManifests)->with(['originPort:id,city', 'destinationPort:id,city'])
            ->withCount('items')
            ->latest();

        $status = strtoupper(trim((string) $request->query('status', '')));
        if ($status !== '' && $status !== 'ALL') {
            if ($status === 'PREPARING') {
                $query->whereIn('status', OpsManifest::LOADING_STATUSES);
            } elseif ($status === 'ARRIVED') {
                $query->whereIn('status', [OpsManifest::STATUS_ARRIVED, OpsManifest::STATUS_UNLOADED]);
            } else {
                $query->where('status', $status);
            }
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->query('search'));
            $query->where(function ($sq) use ($term): void {
                $sq->where('manifest_number', 'LIKE', "%{$term}%")
                    ->orWhere('vessel_or_vehicle_name', 'LIKE', "%{$term}%")
                    ->orWhere('voyage_number', 'LIKE', "%{$term}%")
                    ->orWhere('origin_port_id', 'LIKE', "%{$term}%")
                    ->orWhere('destination_port_id', 'LIKE', "%{$term}%");
            });
        }

        $manifests = $query->paginate(10)->withQueryString();

        $loadingPlaceholders = implode(', ', array_fill(0, count(OpsManifest::LOADING_STATUSES), '?'));
        $statsRow = (clone $scopedManifests)
            ->selectRaw(
                "COUNT(*) AS all_count,
                COALESCE(SUM(CASE WHEN status IN ({$loadingPlaceholders}) THEN 1 ELSE 0 END), 0) AS preparing_count,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS sealed_count,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS sailing_count,
                COALESCE(SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END), 0) AS arrived_count",
                [
                    ...OpsManifest::LOADING_STATUSES,
                    OpsManifest::STATUS_LOCKED_SEALED,
                    OpsManifest::STATUS_SAILING,
                    OpsManifest::STATUS_ARRIVED,
                    OpsManifest::STATUS_UNLOADED,
                ]
            )
            ->toBase()
            ->first();

        $stats = [
            'all' => (int) ($statsRow->all_count ?? 0),
            'preparing' => (int) ($statsRow->preparing_count ?? 0),
            'sealed' => (int) ($statsRow->sealed_count ?? 0),
            'sailing' => (int) ($statsRow->sailing_count ?? 0),
            'arrived' => (int) ($statsRow->arrived_count ?? 0),
        ];

        return view('operator.manifests.index', [
            'role' => 'operator',
            'manifests' => $manifests,
            'stats' => $stats,
        ]);
    }

    public function create()
    {
        $user = Auth::guard('operator')->user();
        $profile = $user?->operatorProfile;
        $countryCode = strtoupper((string) ($profile?->country_code ?? ''));

        $originPorts = Port::activeApproved()
            ->when($countryCode !== '', fn ($q) => $q->where('country_code', $countryCode))
            ->orderBy('name')
            ->get();

        $destinationPorts = Port::activeApproved()->orderBy('name')->get();
        $allPorts = $originPorts->merge($destinationPorts)->unique('id');

        $portMeta = $allPorts->mapWithKeys(function (Port $port): array {
            $cc = strtoupper((string) $port->country_code);
            $group = $this->reachability->resolveLandmassGroup($cc, (float) $port->latitude, (float) $port->longitude);

            return [
                $port->id => [
                    'id' => $port->id,
                    'country_code' => $cc,
                    'port_type' => strtoupper((string) $port->port_type),
                    'landmass_group' => $group,
                ],
            ];
        })->all();

        return view('operator.manifests.create', [
            'role' => 'operator',
            'ports' => $destinationPorts,
            'originPorts' => $originPorts,
            'destinationPorts' => $destinationPorts,
            'portMeta' => $portMeta,
            'defaultEtdLocal' => $this->timezone->formatForLocalInput(now()->addHours(6), $user),
            'defaultEtaLocal' => $this->timezone->formatForLocalInput(now()->addDays(2), $user),
            'defaultCutOffLocal' => $this->timezone->formatForLocalInput(now()->addHours(4), $user),
        ]);
    }

    public function store(Request $request)
    {
        $user = Auth::guard('operator')->user();
        $profile = $user?->operatorProfile;
        $countryCode = strtoupper((string) ($profile?->country_code ?? ''));
        if (! $profile || $countryCode === '') {
            abort(403, __('Operator country profile missing.'));
        }

        $validated = $request->validate([
            'origin_port_id' => 'required|string|exists:ports,id',
            'destination_port_id' => 'required|string|different:origin_port_id|exists:ports,id',
            'vessel_or_vehicle_name' => 'required|string|max:255',
            'voyage_number' => 'required|string|max:50',
            'departure_eta' => 'required|date',
            'arrival_eta' => 'required|date',
            'cut_off_at' => 'nullable|date',
            'transport_mode' => 'required|in:SEA,TRUCK,AIR',
            'max_weight_kg' => 'nullable|numeric|min:0.01|max:99999999.99',
            'max_volume_cbm' => 'nullable|numeric|min:0.01|max:99999999.99',
            'segregation_type' => ['nullable', Rule::in(ManifestCapacityService::SEGREGATIONS)],
        ], [
            'destination_port_id.different' => __('Destination hub must be different from origin hub.'),
        ]);

        $originPort = Port::activeApproved()->find($validated['origin_port_id']);
        $destPort = Port::activeApproved()->find($validated['destination_port_id']);
        if (! $originPort || ! $destPort) {
            throw ValidationException::withMessages([
                'origin_port_id' => __('Both origin and destination hubs must be active and approved.'),
            ]);
        }

        if (strtoupper((string) $originPort->country_code) !== $countryCode) {
            throw ValidationException::withMessages([
                'origin_port_id' => __('Origin hub must belong to your assigned country (:country).', ['country' => $countryCode]),
            ]);
        }

        $this->assertModeCompatiblePorts($validated['transport_mode'], $originPort, $destPort);

        $departureUtc = $this->timezone->parseLocalInputToUtc($validated['departure_eta'], $user);
        $arrivalUtc = $this->timezone->parseLocalInputToUtc($validated['arrival_eta'], $user);
        $cutOffUtc = ! empty($validated['cut_off_at'])
            ? $this->timezone->parseLocalInputToUtc($validated['cut_off_at'], $user)
            : null;

        if (! $departureUtc || $departureUtc->lt(now()->subMinutes(2))) {
            throw ValidationException::withMessages([
                'departure_eta' => __('Estimated departure cannot be in the past.'),
            ]);
        }

        if (! $arrivalUtc || $arrivalUtc->lte($departureUtc)) {
            throw ValidationException::withMessages([
                'arrival_eta' => __('Arrival ETA must be later than departure ETA.'),
            ]);
        }

        if ($cutOffUtc) {
            if ($cutOffUtc->lt(now()->subMinutes(2))) {
                throw ValidationException::withMessages([
                    'cut_off_at' => __('Load cut-off cannot be in the past.'),
                ]);
            }
            if ($cutOffUtc->gt($departureUtc)) {
                throw ValidationException::withMessages([
                    'cut_off_at' => __('Load cut-off must be on or before departure ETA.'),
                ]);
            }
        }

        $manifestNumber = sprintf(
            'MMK-%s-%s-%s',
            $validated['origin_port_id'],
            $validated['destination_port_id'],
            date('Ymd').'-'.strtoupper(Str::random(3))
        );

        $manifest = OpsManifest::create([
            'id' => Str::uuid()->toString(),
            'manifest_number' => $manifestNumber,
            'origin_port_id' => $originPort->id,
            'destination_port_id' => $destPort->id,
            'vessel_or_vehicle_name' => trim($validated['vessel_or_vehicle_name']),
            'voyage_number' => strtoupper(trim($validated['voyage_number'])),
            'transport_mode' => $validated['transport_mode'],
            'segregation_type' => $validated['segregation_type'] ?? 'GENERAL',
            'max_weight_kg' => $validated['max_weight_kg'] ?? 10000,
            'max_volume_cbm' => $validated['max_volume_cbm'] ?? 33,
            'departure_eta' => $departureUtc,
            'arrival_eta' => $arrivalUtc,
            'cut_off_at' => $cutOffUtc,
            'status' => OpsManifest::STATUS_PREPARING,
            'scheduled_etd' => $departureUtc,
            'scheduled_eta' => $arrivalUtc,
        ]);

        AuditLogService::record(
            'MANIFEST_CREATED',
            'OpsManifest',
            $manifest->id,
            null,
            [
                'manifest_number' => $manifest->manifest_number,
                'origin_port_id' => $manifest->origin_port_id,
                'destination_port_id' => $manifest->destination_port_id,
                'transport_mode' => $manifest->transport_mode,
            ],
            $request,
            $user,
            'OPERATOR'
        );

        return redirect()->route('operator.manifests.show', $manifest->id)
            ->with('success', __('Voyage manifest :number created. You can now allocate consignments.', ['number' => $manifestNumber]));
    }

    public function show(string $id)
    {
        $user = Auth::guard('operator')->user();
        $profile = $user?->operatorProfile;

        $manifest = OpsManifest::forOperatorCountry($profile)->with([
            'originPort',
            'destinationPort',
            'manifestItems.cargoBooking.shipper',
            'manifestItems.shipmentLeg',
        ])->findOrFail($id);

        if (! $manifest->transport_mode) {
            $manifest->loadMissing('manifestItems.cargoBooking.route');
        }

        $isOriginOperator = $this->isOriginOperator($manifest, $profile);
        $canVerifyArrivalSeal = $this->isDestinationOperator($manifest, $profile);
        $isOpenForLoading = in_array($manifest->status, OpsManifest::LOADING_STATUSES, true);

        $availableLegs = collect();
        if ($isOriginOperator && $isOpenForLoading) {
            $availableLegs = OpsShipmentLeg::with([
                'cargoBooking.shipper',
                'cargoBooking.escrowLedger',
                'cargoBooking' => fn ($bookings) => $bookings->withExists([
                    'invoices as has_blocked_invoice' => fn ($invoices) => $invoices->whereIn('payment_status', [
                        AdmInvoice::STATUS_REFUNDED, AdmInvoice::STATUS_PARTIALLY_REFUNDED, AdmInvoice::STATUS_CANCELLED,
                    ]),
                    'shipmentLegs as has_failed_leg' => fn ($legs) => $legs->where('status', OpsShipmentLeg::STATUS_FAILED),
                ]),
            ])
                ->where('from_hub_id', $manifest->origin_port_id)
                ->where('to_hub_id', $manifest->destination_port_id)
                ->whereNull('manifest_id')
                ->whereIn('status', [OpsShipmentLeg::STATUS_PENDING, OpsShipmentLeg::STATUS_ASSIGNED])
                ->when($manifest->transport_mode, fn ($q) => $q->where('transport_mode', $manifest->transport_mode))
                ->whereHas('cargoBooking', function ($bq) use ($manifest): void {
                    $bq->paidSettled()
                        ->whereNotIn('cargo_status', [
                            OpsCargoBooking::STATUS_DRAFT,
                            OpsCargoBooking::STATUS_FAILED,
                            OpsCargoBooking::STATUS_CANCELLED,
                            OpsCargoBooking::STATUS_DELIVERED,
                            OpsCargoBooking::STATUS_WEATHER_HOLD,
                            OpsCargoBooking::STATUS_CLAIM_HOLD,
                        ])
                        ->whereDoesntHave('manifestItems', fn ($mq) => $mq->where('manifest_id', $manifest->id));
                })
                ->orderBy('sequence_order')
                ->get()
                ->filter(function (OpsShipmentLeg $leg) use ($manifest): bool {
                    $booking = $leg->cargoBooking;
                    if (! $booking || $booking->isExecutionHalted() || $booking->escrowLedger?->isFrozenOrRefunded()
                        || $booking->has_blocked_invoice || $booking->has_failed_leg) {
                        return false;
                    }

                    if (in_array($booking->cargo_type, ['HAZMAT', 'DANGEROUS_GOODS'], true) && $manifest->segregation_type !== 'HAZMAT_CERTIFIED') {
                        return false;
                    }

                    if ($booking->cargo_type === 'REEFER_PERISHABLE' && $manifest->segregation_type !== 'REEFER_COLD_CHAIN') {
                        return false;
                    }

                    return true;
                })
                ->values();
        }

        $hasInTransitLeg = $manifest->manifestItems->contains(
            fn (OpsManifestItem $item): bool => $item->shipmentLeg?->status === OpsShipmentLeg::STATUS_IN_TRANSIT
        );

        return view('operator.manifests.show', [
            'departureForecast' => app(DepartureForecast::class)->forManifest($manifest),
            'role' => 'operator',
            'manifest' => $manifest,
            'availableLegs' => $availableLegs,
            'manifestLoad' => $this->capacity->totals($manifest),
            'requiresIsoContainer' => app(ManifestSealService::class)->requiresIsoContainer($manifest),
            'isOriginOperator' => $isOriginOperator,
            'canVerifyArrivalSeal' => $canVerifyArrivalSeal,
            'canDepart' => $isOriginOperator && $manifest->status === OpsManifest::STATUS_LOCKED_SEALED && $manifest->seal_status === 'SEALED_INTACT' && $manifest->manifestItems->isNotEmpty(),
            'canArrive' => $canVerifyArrivalSeal && $manifest->status === OpsManifest::STATUS_SAILING,
            'canBroadcastGps' => ($isOriginOperator || $canVerifyArrivalSeal) && $manifest->status === OpsManifest::STATUS_SAILING && $hasInTransitLeg,
            'editEtdLocal' => $this->timezone->formatForLocalInput($manifest->departure_eta, $user),
            'editEtaLocal' => $this->timezone->formatForLocalInput($manifest->arrival_eta, $user),
            'editCutOffLocal' => $this->timezone->formatForLocalInput($manifest->cut_off_at, $user),
        ]);
    }

    public function update(Request $request, string $id)
    {
        $user = Auth::guard('operator')->user();
        $profile = $user?->operatorProfile;

        return DB::transaction(function () use ($request, $id, $user, $profile) {
            $manifest = OpsManifest::forOperatorCountry($profile)
                ->with(['originPort', 'manifestItems.cargoBooking'])
                ->lockForUpdate()
                ->findOrFail($id);

            $this->authorizeOriginOperator($manifest, $profile);

            if (! in_array($manifest->status, OpsManifest::LOADING_STATUSES, true)) {
                throw ValidationException::withMessages([
                    'manifest' => __('Only an open preparing manifest can be edited.'),
                ]);
            }

            $validated = $request->validate([
                'vessel_or_vehicle_name' => 'required|string|max:255',
                'voyage_number' => 'required|string|max:50',
                'departure_eta' => 'required|date',
                'arrival_eta' => 'required|date',
                'cut_off_at' => 'nullable|date',
                'max_weight_kg' => 'required|numeric|min:0.01|max:99999999.99',
                'max_volume_cbm' => 'required|numeric|min:0.01|max:99999999.99',
                'segregation_type' => ['required', Rule::in(ManifestCapacityService::SEGREGATIONS)],
            ]);

            $departureUtc = $this->timezone->parseLocalInputToUtc($validated['departure_eta'], $user);
            $arrivalUtc = $this->timezone->parseLocalInputToUtc($validated['arrival_eta'], $user);
            $cutOffUtc = ! empty($validated['cut_off_at'])
                ? $this->timezone->parseLocalInputToUtc($validated['cut_off_at'], $user)
                : null;

            if (! $departureUtc || ! $arrivalUtc || $arrivalUtc->lte($departureUtc)) {
                throw ValidationException::withMessages([
                    'arrival_eta' => __('Arrival ETA must be later than departure ETA.'),
                ]);
            }

            if ($cutOffUtc && $cutOffUtc->gt($departureUtc)) {
                throw ValidationException::withMessages([
                    'cut_off_at' => __('Load cut-off must be on or before departure ETA.'),
                ]);
            }

            $totals = $this->capacity->totals($manifest);
            if ((float) $validated['max_weight_kg'] < $totals['kg'] || (float) $validated['max_volume_cbm'] < $totals['cbm']) {
                throw ValidationException::withMessages([
                    'manifest' => __('Capacity limits cannot be lowered below currently loaded cargo (:kg kg / :cbm cbm).', [
                        'kg' => number_format($totals['kg'], 2),
                        'cbm' => number_format($totals['cbm'], 2),
                    ]),
                ]);
            }

            $loadedBookings = $manifest->manifestItems->pluck('cargoBooking')->filter();
            if ($loadedBookings->contains(fn (OpsCargoBooking $b) => in_array($b->cargo_type, ['HAZMAT', 'DANGEROUS_GOODS'], true))
                && $validated['segregation_type'] !== 'HAZMAT_CERTIFIED') {
                throw ValidationException::withMessages([
                    'segregation_type' => __('Loaded dangerous goods require keeping HAZMAT_CERTIFIED segregation.'),
                ]);
            }
            if ($loadedBookings->contains('cargo_type', 'REEFER_PERISHABLE')
                && $validated['segregation_type'] !== 'REEFER_COLD_CHAIN') {
                throw ValidationException::withMessages([
                    'segregation_type' => __('Loaded perishables require keeping REEFER_COLD_CHAIN segregation.'),
                ]);
            }

            $before = $manifest->only([
                'vessel_or_vehicle_name',
                'voyage_number',
                'departure_eta',
                'arrival_eta',
                'cut_off_at',
                'max_weight_kg',
                'max_volume_cbm',
                'segregation_type',
            ]);

            $previousSchedule = clone $manifest;
            $manifest->update([
                'vessel_or_vehicle_name' => trim($validated['vessel_or_vehicle_name']),
                'voyage_number' => strtoupper(trim($validated['voyage_number'])),
                'departure_eta' => $departureUtc,
                'arrival_eta' => $arrivalUtc,
                'scheduled_etd' => $departureUtc,
                'scheduled_eta' => $arrivalUtc,
                'cut_off_at' => $cutOffUtc,
                'max_weight_kg' => $validated['max_weight_kg'],
                'max_volume_cbm' => $validated['max_volume_cbm'],
                'segregation_type' => $validated['segregation_type'],
            ]);

            if ($manifest->wasChanged(['scheduled_etd', 'scheduled_eta', 'departure_eta', 'arrival_eta'])) {
                $schedule = app(ManifestSchedule::class);
                foreach ($manifest->shipmentLegs()->orderBy('id')->lockForUpdate()->get() as $leg) {
                    $schedule->confirm($leg, $manifest, $user, $previousSchedule);
                }
                app(ShipmentEta::class)->manifestChanged($manifest);
            }

            AuditLogService::record(
                'MANIFEST_UPDATED',
                'OpsManifest',
                $manifest->id,
                $before,
                $manifest->only(array_keys($before)),
                $request,
                $user,
                'OPERATOR'
            );

            return back()->with('success', __('Manifest :number schedule and capacity updated.', ['number' => $manifest->manifest_number]));
        }, 3);
    }

    public function destroy(Request $request, string $id)
    {
        $user = Auth::guard('operator')->user();
        $profile = $user?->operatorProfile;

        return DB::transaction(function () use ($request, $id, $user, $profile) {
            $manifest = OpsManifest::forOperatorCountry($profile)
                ->with('originPort')
                ->lockForUpdate()
                ->findOrFail($id);

            $this->authorizeOriginOperator($manifest, $profile);

            if (! in_array($manifest->status, OpsManifest::LOADING_STATUSES, true)) {
                return back()->with('error', __('Only an open preparing manifest can be cancelled.'));
            }

            if ($manifest->manifestItems()->exists() || $manifest->shipmentLegs()->exists()) {
                return back()->with('error', __('Remove all allocated consignments before cancelling this manifest.'));
            }

            $snapshot = [
                'manifest_number' => $manifest->manifest_number,
                'origin_port_id' => $manifest->origin_port_id,
                'destination_port_id' => $manifest->destination_port_id,
            ];

            $manifest->delete();

            AuditLogService::record(
                'MANIFEST_CANCELLED',
                'OpsManifest',
                $id,
                $snapshot,
                null,
                $request,
                $user,
                'OPERATOR'
            );

            return redirect()->route('operator.manifests.index')
                ->with('success', __('Empty manifest :number cancelled.', ['number' => $snapshot['manifest_number']]));
        }, 3);
    }

    public function removeItem(Request $request, string $id, string $itemId)
    {
        $user = Auth::guard('operator')->user();
        $profile = $user?->operatorProfile;

        return DB::transaction(function () use ($request, $id, $itemId, $user, $profile) {
            $manifest = OpsManifest::forOperatorCountry($profile)
                ->with('originPort')
                ->lockForUpdate()
                ->findOrFail($id);

            $this->authorizeOriginOperator($manifest, $profile);

            if (! in_array($manifest->status, OpsManifest::LOADING_STATUSES, true)) {
                return back()->with('error', __('Items can only be removed while the manifest is open and unsealed.'));
            }

            $item = $manifest->manifestItems()->lockForUpdate()->findOrFail($itemId);
            $leg = $item->shipment_leg_id
                ? OpsShipmentLeg::lockForUpdate()->find($item->shipment_leg_id)
                : null;

            if ($leg && in_array($leg->status, [
                OpsShipmentLeg::STATUS_IN_TRANSIT,
                OpsShipmentLeg::STATUS_ARRIVED_HUB,
                OpsShipmentLeg::STATUS_HANDED_OVER,
                OpsShipmentLeg::STATUS_COMPLETED,
            ], true)) {
                return back()->with('error', __('Cannot remove a shipment leg that is already in transit or completed.'));
            }

            if ($leg?->manifest_id === $manifest->id) {
                app(ManifestSchedule::class)->confirm($leg, null, $user, $manifest);
            }

            $before = [
                'cargo_booking_id' => $item->cargo_booking_id,
                'shipment_leg_id' => $item->shipment_leg_id,
                'container_serial_number' => $item->container_serial_number,
            ];

            $item->delete();

            AuditLogService::record(
                'MANIFEST_ITEM_REMOVED',
                'OpsManifest',
                $manifest->id,
                $before,
                null,
                $request,
                $user,
                'OPERATOR'
            );

            return back()->with('success', __('Consignment removed from manifest :number.', ['number' => $manifest->manifest_number]));
        }, 3);
    }

    public function assignLeg(Request $request, string $id)
    {
        $request->merge([
            'container_serial_number' => strtoupper(trim((string) $request->input('container_serial_number'))),
        ]);

        $validated = $request->validate([
            'shipment_leg_id' => 'required|uuid|exists:ops_shipment_legs,id',
            'container_serial_number' => 'required|string|max:20',
            'container_type' => 'required|in:DRY_20FT,DRY_40FT,REEFER_40HC',
        ]);

        return DB::transaction(fn () => $this->allocateLeg($id, $validated), 3);
    }

    private function allocateLeg(string $id, array $validated)
    {
        $user = Auth::guard('operator')->user();
        $profile = $user?->operatorProfile;
        $manifest = OpsManifest::forOperatorCountry($profile)->with('originPort')->lockForUpdate()->findOrFail($id);

        $this->authorizeOriginOperator($manifest, $profile);

        $leg = OpsShipmentLeg::with(['cargoBooking.escrowLedger', 'cargoBooking.invoices', 'cargoBooking.shipmentLegs'])
            ->lockForUpdate()->findOrFail($validated['shipment_leg_id']);

        $booking = $leg->cargoBooking;
        if (! $booking) {
            return back()->with('error', __('Booking not found for the selected shipment leg.'));
        }

        $isPaid = $booking->invoices->contains('payment_status', AdmInvoice::STATUS_PAID_SETTLED);
        if (! $isPaid || $booking->cargo_status === OpsCargoBooking::STATUS_DRAFT) {
            return back()->with('error', __('Only paid and approved consignments can be loaded onto a manifest.'));
        }

        if (
            in_array($leg->status, [OpsShipmentLeg::STATUS_FAILED, OpsShipmentLeg::STATUS_CANCELLED, OpsShipmentLeg::STATUS_COMPLETED], true)
            || $this->isBookingHaltedOrRefunded($booking)
        ) {
            return back()->with('error', __('Cannot consolidate a halted, failed, or refunded shipment leg.'));
        }

        if ($leg->from_hub_id !== $manifest->origin_port_id || $leg->to_hub_id !== $manifest->destination_port_id) {
            return back()->with('error', __('Leg segment hubs do not match this manifest corridor.'));
        }

        if ($leg->manifest_id !== null && $leg->manifest_id !== $manifest->id) {
            return back()->with('error', __('Shipment leg is already consolidated onto another manifest.'));
        }

        $alreadyInManifest = OpsManifestItem::where('manifest_id', $manifest->id)
            ->where('cargo_booking_id', $booking->id)
            ->exists();
        if ($alreadyInManifest) {
            return back()->with('warning', __('Booking :tracking is already allocated to this manifest.', ['tracking' => $booking->tracking_number]));
        }

        $this->capacity->assertLoadable($manifest, $booking, $leg);

        OpsManifestItem::firstOrCreate(
            [
                'manifest_id' => $manifest->id,
                'shipment_leg_id' => $leg->id,
            ],
            [
                'cargo_booking_id' => $leg->cargo_booking_id,
                'container_serial_number' => $validated['container_serial_number'],
                'container_type' => $validated['container_type'],
                'seal_number' => 'PENDING_SEAL',
            ]
        );

        app(ManifestSchedule::class)->allocate($leg, $manifest, $user);

        $this->escrowService->syncFromLegProgress($booking, $leg->fresh());

        return back()->with('success', __('Consolidated leg #:seq into container :serial on :manifest.', [
            'seq' => $leg->sequence_order,
            'serial' => $validated['container_serial_number'],
            'manifest' => $manifest->manifest_number,
        ]));
    }

    public function seal(Request $request, string $id, CustomsDocumentVault $vault)
    {
        return DB::transaction(fn () => $this->sealManifest($request, $id, $vault), 3);
    }

    private function sealManifest(Request $request, string $id, CustomsDocumentVault $vault)
    {
        $user = Auth::guard('operator')->user();
        $profile = $user?->operatorProfile;
        $manifest = OpsManifest::forOperatorCountry($profile)
            ->with(['manifestItems.cargoBooking.route', 'manifestItems.shipmentLeg', 'originPort', 'destinationPort'])
            ->lockForUpdate()
            ->findOrFail($id);

        $this->authorizeOriginOperator($manifest, $profile);

        if ($manifest->manifestItems->isEmpty()) {
            return back()->with('error', __('Cannot seal an empty manifest. Allocate at least one consignment first.'));
        }

        if (! in_array($manifest->status, OpsManifest::LOADING_STATUSES, true)) {
            return back()->withErrors(['manifest' => __('Only an open manifest can be sealed.')]);
        }

        $request->merge(['iso_container_number' => strtoupper(trim((string) $request->input('iso_container_number'))) ?: null]);
        $seal = $request->validate([
            'iso_container_number' => [Rule::requiredIf(app(ManifestSealService::class)->requiresIsoContainer($manifest)), 'nullable', 'regex:/^[A-Z]{4}\d{7}$/'],
            'origin_seal_number' => 'required|string|max:48',
        ]);
        $vault->assertManifestReady($manifest);
        $bookingIds = $manifest->manifestItems->pluck('cargo_booking_id')->filter()->unique()->values();
        $freshBookings = $bookingIds->isNotEmpty()
            ? OpsCargoBooking::with(['escrowLedger', 'invoices', 'shipmentLegs'])
                ->whereIn('id', $bookingIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id')
            : collect();
        foreach ($manifest->manifestItems as $item) {
            $booking = $item->cargo_booking_id ? $freshBookings->get($item->cargo_booking_id) : null;
            if (! $booking || ! $booking->invoices->contains('payment_status', AdmInvoice::STATUS_PAID_SETTLED)
                || $booking->cargo_status === 'CUSTOMS_HOLD' || $this->isBookingHaltedOrRefunded($booking)) {
                throw ValidationException::withMessages([
                    'manifest' => __('Remove unpaid or blocked shipments before sealing this manifest.'),
                ]);
            }
            $item->setRelation('cargoBooking', $booking);
        }

        $manifest->update([
            ...$seal,
            'seal_status' => 'SEALED_INTACT',
            'status' => OpsManifest::STATUS_LOCKED_SEALED,
        ]);

        foreach ($manifest->manifestItems as $item) {
            $sealCode = $seal['origin_seal_number'];
            $item->update(['seal_number' => $sealCode]);

            if ($item->shipment_leg_id) {
                $leg = OpsShipmentLeg::lockForUpdate()->findOrFail($item->shipment_leg_id);
                app(ManifestSchedule::class)->confirm($leg, $manifest, $user);
            }

            if ($item->cargoBooking) {
                $targetStatus = $item->cargoBooking->cargo_status === OpsCargoBooking::STATUS_BOOKED
                    && $item->cargoBooking->hasPickupOrLegacyProgress()
                    && $item->shipmentLeg?->sequence_order === 1
                    ? OpsCargoBooking::STATUS_GATE_IN
                    : $item->cargoBooking->cargo_status;

                if ($targetStatus !== $item->cargoBooking->cargo_status) {
                    $item->cargoBooking->update(['cargo_status' => $targetStatus]);
                }

                OpsTrackingEvent::create([
                    'cargo_booking_id' => $item->cargoBooking->id,
                    'event_type' => 'manifest_sealed',
                    'source' => 'operator',
                    'actor_role' => 'operator',
                    'actor_user_id' => $user?->id,
                    'event_name' => "Consignment Manifested & Sealed into Container {$item->container_serial_number} (Seal: {$sealCode})",
                    'current_status' => $targetStatus,
                    'operator_id' => $profile?->id,
                    ...OpsTrackingEvent::hubLocation($manifest->originPort),
                    'event_timestamp' => now(),
                ]);

                if ($item->shipmentLeg) {
                    $this->escrowService->syncFromLegProgress($item->cargoBooking, $item->shipmentLeg);
                }

                WaNotificationService::notifyBookingStatusUpdated(
                    $item->cargoBooking,
                    "Manifested & Sealed ({$item->container_serial_number} / {$sealCode})"
                );
            }
        }

        AuditLogService::record(
            'MANIFEST_SEALED',
            'OpsManifest',
            $manifest->id,
            ['status' => OpsManifest::STATUS_PREPARING, 'seal_status' => 'UNSEALED'],
            [
                'status' => OpsManifest::STATUS_LOCKED_SEALED,
                'seal_status' => 'SEALED_INTACT',
                'origin_seal_number' => $seal['origin_seal_number'],
                'iso_container_number' => $seal['iso_container_number'] ?? null,
            ],
            $request,
            $user,
            'OPERATOR'
        );

        return back()->with('success', __('Manifest :number locked and security seals affixed.', ['number' => $manifest->manifest_number]));
    }

    public function depart(Request $request, string $id)
    {
        $user = Auth::guard('operator')->user();
        $profile = $user?->operatorProfile;

        [$manifest, $dispatched] = DB::transaction(function () use ($request, $id, $user, $profile): array {
            $manifest = OpsManifest::forOperatorCountry($profile)
                ->with(['originPort', 'destinationPort', 'manifestItems'])
                ->lockForUpdate()
                ->findOrFail($id);

            $this->authorizeOriginOperator($manifest, $profile);

            if ($manifest->status !== OpsManifest::STATUS_LOCKED_SEALED || $manifest->seal_status !== 'SEALED_INTACT') {
                throw ValidationException::withMessages([
                    'manifest' => __('Manifest must be locked and sealed before departure.'),
                ]);
            }

            if ($manifest->manifestItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'manifest' => __('Cannot depart an empty manifest.'),
                ]);
            }

            $bookingIds = $manifest->manifestItems->pluck('cargo_booking_id')->filter()->unique()->sort()->values();
            $lockedBookings = $bookingIds->isNotEmpty()
                ? OpsCargoBooking::with(['shipper', 'shipmentLegs', 'escrowLedger'])
                    ->whereIn('id', $bookingIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id')
                : collect();

            $lockedLegs = $bookingIds->isNotEmpty()
                ? OpsShipmentLeg::with(['fromHub', 'toHub', 'manifest'])
                    ->where('manifest_id', $manifest->id)
                    ->where('from_hub_id', $manifest->origin_port_id)
                    ->where('to_hub_id', $manifest->destination_port_id)
                    ->when($manifest->transport_mode, fn ($query, $mode) => $query->where('transport_mode', $mode))
                    ->whereIn('cargo_booking_id', $bookingIds)
                    ->lockForUpdate()
                    ->get()
                    ->groupBy('cargo_booking_id')
                : collect();

            $dispatched = [];
            foreach ($manifest->manifestItems->sortBy('cargo_booking_id') as $item) {
                $booking = $lockedBookings->get($item->cargo_booking_id);
                if (! $booking) {
                    throw (new ModelNotFoundException)->setModel(OpsCargoBooking::class, [$item->cargo_booking_id]);
                }
                $matchingLegs = ($lockedLegs->get($booking->id) ?? collect())
                    ->when($item->shipment_leg_id, fn ($c, $legId) => $c->where('id', $legId))
                    ->values();
                if ($matchingLegs->count() !== 1) {
                    throw ValidationException::withMessages([
                        'manifest' => __('An allocated shipment leg no longer matches the manifest corridor or transport mode.'),
                    ]);
                }
                $leg = $matchingLegs->first();
                if ($item->shipment_leg_id === null) {
                    $item->update(['shipment_leg_id' => $leg->id]);
                }
                $this->guard->assertDispatchPreconditions($leg, $booking, $profile, departingManifest: true);
                $this->coordinator->startLegInternal($leg, $booking, $profile, 'manifest-departed');
                $dispatched[] = [$leg, $booking];
            }

            $manifest->update(['status' => OpsManifest::STATUS_SAILING]);

            AuditLogService::record(
                'MANIFEST_DEPARTED',
                'OpsManifest',
                $manifest->id,
                ['status' => OpsManifest::STATUS_LOCKED_SEALED],
                ['status' => OpsManifest::STATUS_SAILING, 'dispatched_legs' => count($dispatched)],
                $request,
                $user,
                'OPERATOR'
            );

            return [$manifest, $dispatched];
        }, 3);

        foreach ($dispatched as [$freshLeg, $booking]) {
            $this->coordinator->broadcastInitialTelemetry($freshLeg, $booking);
            DispatchLegTelemetryJob::queueCompletion($freshLeg);
            WaNotificationService::notifyBookingStatusUpdated($booking, "Manifest {$manifest->manifest_number} Departed (Leg #{$freshLeg->sequence_order})");
            if ($booking->shipper) {
                $booking->shipper->notify(new ShipmentStatusNotification(
                    $booking->tracking_number,
                    (string) $booking->cargo_status,
                    __('Manifest Departed'),
                    __('Manifest :manifest departed with Leg #:seq (:mode).', [
                        'manifest' => $manifest->manifest_number,
                        'seq' => $freshLeg->sequence_order,
                        'mode' => $freshLeg->transport_mode,
                    ]),
                    route('customer.bookings.show', $booking->id, false)
                ));
            }
        }

        return back()->with('success', __('Manifest :number departed and :count leg(s) are now in transit.', [
            'number' => $manifest->manifest_number,
            'count' => count($dispatched),
        ]));
    }

    public function arrive(Request $request, string $id)
    {
        $user = Auth::guard('operator')->user();
        $profile = $user?->operatorProfile;

        $manifest = DB::transaction(function () use ($request, $id, $user, $profile): OpsManifest {
            $manifest = OpsManifest::forOperatorCountry($profile)
                ->with(['destinationPort', 'manifestItems.shipmentLeg'])
                ->lockForUpdate()
                ->findOrFail($id);

            if (! $this->isDestinationOperator($manifest, $profile)) {
                abort(403, __('Only the destination country desk can mark this manifest as arrived.'));
            }

            if (! in_array($manifest->status, [OpsManifest::STATUS_SAILING, OpsManifest::STATUS_ARRIVED], true)) {
                throw ValidationException::withMessages([
                    'manifest' => __('Only a sailing/in-transit manifest can be marked as arrived.'),
                ]);
            }

            if ($manifest->status === OpsManifest::STATUS_SAILING) {
                $manifest->update(['status' => OpsManifest::STATUS_ARRIVED]);

                AuditLogService::record(
                    'MANIFEST_ARRIVED',
                    'OpsManifest',
                    $manifest->id,
                    ['status' => OpsManifest::STATUS_SAILING],
                    ['status' => OpsManifest::STATUS_ARRIVED],
                    $request,
                    $user,
                    'OPERATOR'
                );
            }

            $arrivedLegs = $manifest->manifestItems
                ->pluck('shipmentLeg')
                ->filter(fn (?OpsShipmentLeg $leg): bool => $leg?->manifest_id === $manifest->id
                    && $leg->status === OpsShipmentLeg::STATUS_IN_TRANSIT)
                ->unique('id')
                ->sortBy('cargo_booking_id');

            foreach ($arrivedLegs as $leg) {
                $this->legExecution->completeLegAndAdvanceChain($leg, $profile);
            }

            return $manifest;
        }, 3);

        return back()->with('success', __('Manifest :number marked arrived. Arrival seal verification is now unlocked.', [
            'number' => $manifest->manifest_number,
        ]));
    }

    public function gpsPush(Request $request, string $id): JsonResponse
    {
        $actor = Auth::guard('operator')->user()?->operatorProfile;
        if (! $actor) {
            abort(403, __('Operator profile missing.'));
        }

        $validated = $request->validate([
            'measured_at_ms' => ['nullable', 'integer', 'min:1'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'speed_knots' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'heading_degrees' => ['nullable', 'numeric', 'min:0', 'max:360'],
        ]);

        $manifest = OpsManifest::forOperatorCountry($actor)
            ->with(['originPort', 'destinationPort', 'manifestItems.shipmentLeg.cargoBooking', 'manifestItems.shipmentLeg.fromHub'])
            ->findOrFail($id);

        if ($manifest->status !== OpsManifest::STATUS_SAILING) {
            return response()->json([
                'success' => false,
                'message' => __('Manifest GPS broadcast is only permitted while manifest is SAILING.'),
            ], 422);
        }

        $inTransitLegs = $manifest->manifestItems
            ->pluck('shipmentLeg')
            ->filter(fn (?OpsShipmentLeg $leg): bool => $leg !== null && $leg->status === OpsShipmentLeg::STATUS_IN_TRANSIT && $leg->cargoBooking !== null)
            ->unique('id');

        if ($inTransitLegs->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => __('No in-transit legs are attached to this manifest.'),
            ], 422);
        }

        $now = now();
        $lat = (float) $validated['latitude'];
        $lng = (float) $validated['longitude'];
        $speed = (float) ($validated['speed_knots'] ?? 0);
        $heading = (float) ($validated['heading_degrees'] ?? 0);

        $gps = app(ShipmentGps::class);
        $measuredAt = $gps->measurement($validated);
        $telemetry = OpsFleetTelemetry::create([
            'manifest_id' => $manifest->id,
            'device_id' => 'LIVE-MAN-'.strtoupper(substr((string) $manifest->id, 0, 8)),
            'latitude' => $lat,
            'longitude' => $lng,
            'speed_knots' => $speed,
            'heading_degrees' => $heading,
            'measured_at_ms' => $measuredAt,
            'recorded_at' => $now,
        ]);

        foreach ($inTransitLegs as $leg) {
            $booking = $leg->cargoBooking;
            if ($measuredAt !== null && ! $gps->record($booking, $measuredAt, $lat, $lng)) {
                continue;
            }

            $corridor = ($leg->from_hub_id ?? 'PIN').' -> '.($leg->to_hub_id ?? 'PIN');
            $isLocal = $leg->isLocalDeliveryStep();

            $this->telemetryCache->recordLegStep($leg, [
                'cargo_booking_id' => $booking->id,
                'position_source' => 'device_gps',
                'tracking_number' => $booking->tracking_number,
                'leg_id' => $leg->id,
                'sequence_order' => $leg->sequence_order,
                'leg_type' => $leg->leg_type,
                'transport_mode' => $leg->transport_mode,
                'carrier_name' => $manifest->vessel_or_vehicle_name,
                'corridor' => $corridor,
                'latitude' => $lat,
                'longitude' => $lng,
                'masked_latitude' => $isLocal ? $leg->fromHub?->latitude : $lat,
                'masked_longitude' => $isLocal ? $leg->fromHub?->longitude : $lng,
                'is_local_delivery' => $isLocal,
                'speed_knots' => $speed,
                'heading_degrees' => $heading,
                'status' => OpsShipmentLeg::STATUS_IN_TRANSIT,
                'recorded_at' => $now->toIso8601String(),
            ]);

            try {
                broadcast(new FleetLocationUpdated($telemetry, [
                    'cargo_booking_id' => $booking->id,
                    'position_source' => 'device_gps',
                    'manifest_id' => $manifest->id,
                    'leg_id' => $leg->id,
                    'leg_type' => $leg->leg_type,
                    'transport_mode' => $leg->transport_mode,
                    'carrier_name' => $manifest->vessel_or_vehicle_name,
                    'corridor' => $corridor,
                    'status' => OpsShipmentLeg::STATUS_IN_TRANSIT,
                ]));
            } catch (Throwable) {
            }
        }

        return response()->json([
            'success' => true,
            'telemetry_id' => $telemetry->id,
            'updated_legs' => $inTransitLegs->count(),
            'recorded_at' => $now->toIso8601String(),
        ]);
    }

    private function isOriginOperator(OpsManifest $manifest, ?OpsOperatorProfile $profile): bool
    {
        $originCountry = strtoupper((string) ($manifest->originPort?->country_code ?? ''));
        $opCountry = strtoupper((string) ($profile?->country_code ?? ''));

        return $originCountry !== '' && $opCountry !== '' && $originCountry === $opCountry;
    }

    private function isDestinationOperator(OpsManifest $manifest, ?OpsOperatorProfile $profile): bool
    {
        $destCountry = strtoupper((string) ($manifest->destinationPort?->country_code ?? ''));
        $opCountry = strtoupper((string) ($profile?->country_code ?? ''));

        return $destCountry !== '' && $opCountry !== '' && $destCountry === $opCountry;
    }

    private function authorizeOriginOperator(OpsManifest $manifest, ?OpsOperatorProfile $profile): void
    {
        if (! $this->isOriginOperator($manifest, $profile)) {
            abort(403, __('Only the origin country desk may modify, load, seal, or depart this manifest.'));
        }
    }

    private function isBookingHaltedOrRefunded(OpsCargoBooking $booking): bool
    {
        return $booking->isExecutionHalted()
            || ($booking->escrowLedger?->isFrozenOrRefunded() ?? false)
            || $booking->invoices->contains(fn (AdmInvoice $inv): bool => $inv->isRefundedOrPartial() || $inv->payment_status === AdmInvoice::STATUS_CANCELLED)
            || $booking->shipmentLegs->contains('status', OpsShipmentLeg::STATUS_FAILED);
    }

    private function assertModeCompatiblePorts(string $mode, Port $originPort, Port $destPort): void
    {
        $origType = strtoupper((string) $originPort->port_type);
        $destType = strtoupper((string) $destPort->port_type);

        if ($mode === 'AIR' && ($origType !== 'AIRPORT' || $destType !== 'AIRPORT')) {
            throw ValidationException::withMessages([
                'destination_port_id' => __('AIR manifests require AIRPORT hubs for both origin and destination.'),
            ]);
        }

        if ($mode === 'SEA' && ($origType !== 'SEAPORT' || $destType !== 'SEAPORT')) {
            throw ValidationException::withMessages([
                'destination_port_id' => __('SEA manifests require SEAPORT hubs for both origin and destination.'),
            ]);
        }

        if ($mode === 'TRUCK') {
            $origCc = strtoupper((string) $originPort->country_code);
            $destCc = strtoupper((string) $destPort->country_code);
            $origGroup = $this->reachability->resolveLandmassGroup($origCc, (float) $originPort->latitude, (float) $originPort->longitude);
            $destGroup = $this->reachability->resolveLandmassGroup($destCc, (float) $destPort->latitude, (float) $destPort->longitude);

            if ($origCc === $destCc) {
                if ($origGroup !== $destGroup) {
                    throw ValidationException::withMessages([
                        'destination_port_id' => __('TRUCK manifests cannot cross sea between separated islands (:origin vs :dest).', [
                            'origin' => $origGroup,
                            'dest' => $destGroup,
                        ]),
                    ]);
                }

                return;
            }

            $connectedContinental = ['SG_MAIN', 'MY_PENINSULAR', 'TH_MAIN', 'VN_MAIN', 'KH_MAIN', 'MM_MAIN', 'LA_MAIN'];
            $connectedBorneo = ['ID_KALIMANTAN', 'MY_BORNEO', 'BN_MAIN'];

            $bothContinental = in_array($origGroup, $connectedContinental, true) && in_array($destGroup, $connectedContinental, true);
            $bothBorneo = in_array($origGroup, $connectedBorneo, true) && in_array($destGroup, $connectedBorneo, true);

            if (! $bothContinental && ! $bothBorneo) {
                throw ValidationException::withMessages([
                    'destination_port_id' => __('TRUCK manifests require land-connected hubs and cannot cross open sea corridors.'),
                ]);
            }
        }
    }
}
