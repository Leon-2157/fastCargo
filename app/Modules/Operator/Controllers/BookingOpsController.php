<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Operator\Services\LegExecutionService;
use App\Modules\Operator\Services\ManifestSchedule;
use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\AdmLegPayout;
use App\Modules\Shared\Models\AdmRevenueSplit;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsManifestItem;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\CustomerCreditWalletService;
use App\Modules\Shared\Services\CustomsDocumentPrerequisite;
use App\Modules\Shared\Services\Documents\ShipmentDocumentGenerator;
use App\Modules\Shared\Services\EscrowSettlementService;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\Services\ManifestCapacityService;
use App\Modules\Shared\Services\Maps\BaseMapBuilder;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use App\Modules\Shared\Services\Routing\SmartRerouteService;
use App\Modules\Shared\Services\ShipmentPickup;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BookingOpsController extends Controller
{
    public function __construct(
        private readonly LegExecutionService $legExecution,
        private readonly LiveTelemetryCacheService $telemetryCache,
    ) {}

    private function scopedBookingsQuery(): Builder
    {
        return OpsCargoBooking::query()
            ->forOperatorCountry(Auth::guard('operator')->user()?->operatorProfile)
            ->whereHas('invoices', fn (Builder $iq): Builder => $iq->whereIn('payment_status', [
                AdmInvoice::STATUS_PAID_SETTLED,
                AdmInvoice::STATUS_REFUNDED,
                AdmInvoice::STATUS_PARTIALLY_REFUNDED,
            ]));
    }

    private function isOriginCountryOperator(OpsCargoBooking $booking, ?OpsOperatorProfile $profile): bool
    {
        $originCountry = strtoupper((string) ($booking->originHub?->country_code ?? $booking->route?->originPort?->country_code ?? ''));
        $operatorCountry = strtoupper((string) ($profile?->country_code ?? ''));

        return $originCountry !== '' && $operatorCountry !== '' && $originCountry === $operatorCountry;
    }

    private function authorizeOriginCountry(OpsCargoBooking $booking, ?OpsOperatorProfile $profile): void
    {
        if (! $this->isOriginCountryOperator($booking, $profile)) {
            abort(403, __('Only the origin country desk may perform this action.'));
        }
    }

    private function isBookingHaltedOrRefunded(OpsCargoBooking $booking): bool
    {
        $booking->loadMissing(['escrowLedger', 'invoices', 'shipmentLegs']);

        return $booking->isExecutionHalted()
            || ($booking->escrowLedger?->isFrozenOrRefunded() ?? false)
            || $booking->invoices->contains(fn (AdmInvoice $inv): bool => $inv->isRefundedOrPartial() || $inv->payment_status === AdmInvoice::STATUS_CANCELLED)
            || $booking->shipmentLegs->contains('status', OpsShipmentLeg::STATUS_FAILED);
    }

    public function index(Request $request)
    {
        $profile = Auth::guard('operator')->user()?->operatorProfile;
        $countryCode = strtoupper((string) ($profile?->country_code ?? 'ID'));

        $query = $this->scopedBookingsQuery()
            ->with([
                'originHub',
                'destinationHub',
                'route.originPort',
                'route.destinationPort',
                'shipper:id,name,email',
                'items',
                'manifestItems.manifest',
                'shipmentLegs.fromHub',
                'shipmentLegs.toHub',
                'invoices' => fn ($iq) => $iq->latest(),
                'trackingEvents' => fn ($q) => $q->latestTimeline()->limit(1),
            ])
            ->latest();

        $statusFilter = strtoupper(trim((string) $request->query('status', '')));
        if ($statusFilter !== '' && $statusFilter !== 'ALL') {
            if ($statusFilter === 'IN_TRANSIT') {
                $query->whereIn('cargo_status', [OpsCargoBooking::STATUS_IN_TRANSIT, 'OUT_FOR_DELIVERY']);
            } elseif ($statusFilter === 'READY_FOR_PICKUP') {
                $query->whereIn('cargo_status', OpsCargoBooking::PICKUP_PREPARATION_STATUSES)->whereNotNull('ready_for_pickup_at');
            } elseif ($statusFilter === 'ON_HOLD') {
                $query->whereIn('cargo_status', OpsCargoBooking::HOLDS);
            } else {
                $query->where('cargo_status', $statusFilter);
            }
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->search);
            $query->where('tracking_number', 'LIKE', "%{$term}%");
        }

        $bookings = $query->paginate(12)->withQueryString();

        $stats = [
            'all' => $this->scopedBookingsQuery()->count(),
            'draft' => $this->scopedBookingsQuery()->where('cargo_status', 'DRAFT')->count(),
            'booked' => $this->scopedBookingsQuery()->where('cargo_status', 'BOOKED')->count(),
            'ready_for_pickup' => $this->scopedBookingsQuery()->whereIn('cargo_status', OpsCargoBooking::PICKUP_PREPARATION_STATUSES)
                ->whereNotNull('ready_for_pickup_at')->count(),
            'picked_up' => $this->scopedBookingsQuery()->where('cargo_status', OpsCargoBooking::STATUS_PICKED_UP)->count(),
            'gate_in' => $this->scopedBookingsQuery()->where('cargo_status', 'GATE_IN')->count(),
            'sailing' => $this->scopedBookingsQuery()->where('cargo_status', 'SAILING')->count(),
            'in_transit' => $this->scopedBookingsQuery()->whereIn('cargo_status', [
                OpsCargoBooking::STATUS_IN_TRANSIT,
                'OUT_FOR_DELIVERY',
            ])->count(),
            'on_hold' => $this->scopedBookingsQuery()->whereIn('cargo_status', OpsCargoBooking::HOLDS)->count(),
            'delivered' => $this->scopedBookingsQuery()->where('cargo_status', 'DELIVERED')->count(),
        ];

        $actionableCounts = [];
        foreach ($bookings as $booking) {
            $actionableCounts[$booking->id] = $profile
                ? $booking->shipmentLegs->filter(function (OpsShipmentLeg $leg) use ($profile, $booking): bool {
                    if (in_array($leg->status, [OpsShipmentLeg::STATUS_PENDING, OpsShipmentLeg::STATUS_ASSIGNED], true)) {
                        return $booking->hasPickupOrLegacyProgress() && $this->legExecution->canDispatchLeg($leg, $profile);
                    }

                    if (in_array($leg->status, [OpsShipmentLeg::STATUS_IN_TRANSIT, OpsShipmentLeg::STATUS_ARRIVED_HUB], true)) {
                        return $this->legExecution->canHandoverLeg($leg, $profile)
                            || $this->legExecution->canSignEpodForLeg($leg, $profile);
                    }

                    return false;
                })->count()
                : 0;
        }

        return view('operator.cargo_bookings.index', [
            'role' => 'operator',
            'profile' => $profile,
            'countryCode' => $countryCode,
            'bookings' => $bookings,
            'stats' => $stats,
            'actionableCounts' => $actionableCounts,
        ]);
    }

    public function show(Request $request, string $id, SmartRerouteService $reroute)
    {
        $user = Auth::guard('operator')->user();
        $profile = $user?->operatorProfile;
        $countryCode = strtoupper((string) ($profile?->country_code ?? 'ID'));

        $booking = $this->scopedBookingsQuery()->with([
            'originHub',
            'destinationHub',
            'shipmentLegs.fromHub',
            'shipmentLegs.toHub',
            'shipmentLegs.assignedOperator.user:id,name',
            'invoices' => fn ($q) => $q->latest(),
            'escrowLedger',
            'route.originPort',
            'route.destinationPort',
            'shipper',
            'items',
            'trackingEvents' => fn ($q) => $q->latestTimeline()->with(['actor:id,name', 'operator.user:id,name']),
            'manifests',
            'manifestItems.manifest',
            'inspectionPhotos',
            'customsDocuments',
        ])->findOrFail($id);

        $isOriginCountry = $this->isOriginCountryOperator($booking, $profile);
        $isBookingHalted = $this->isBookingHaltedOrRefunded($booking);

        $openManifests = collect();
        if ($isOriginCountry && ! $isBookingHalted && $booking->cargo_status !== OpsCargoBooking::STATUS_DRAFT) {
            $unassignedLegs = $booking->shipmentLegs->filter(
                fn (OpsShipmentLeg $leg): bool => $leg->manifest_id === null
                    && in_array($leg->status, [OpsShipmentLeg::STATUS_PENDING, OpsShipmentLeg::STATUS_ASSIGNED], true)
                    && $leg->from_hub_id !== null
                    && $leg->to_hub_id !== null
                    && $leg->from_hub_id !== $leg->to_hub_id
            );

            if ($unassignedLegs->isNotEmpty()) {
                $alreadyManifestIds = $booking->manifestItems->pluck('manifest_id')->filter()->all();
                $openManifests = OpsManifest::forOperatorCountry($profile)
                    ->whereIn('status', OpsManifest::LOADING_STATUSES)
                    ->whereNotIn('id', $alreadyManifestIds)
                    ->where(function (Builder $q) use ($unassignedLegs): void {
                        foreach ($unassignedLegs as $leg) {
                            $q->orWhere(function (Builder $sub) use ($leg): void {
                                $sub->where('origin_port_id', $leg->from_hub_id)
                                    ->where('destination_port_id', $leg->to_hub_id)
                                    ->where(function (Builder $modeQ) use ($leg): void {
                                        $modeQ->whereNull('transport_mode')
                                            ->orWhere('transport_mode', $leg->transport_mode);
                                    });
                            });
                        }
                    })
                    ->get();
            }
        }

        $priorPendingMap = [];
        foreach ($booking->shipmentLegs as $leg) {
            $priorPendingMap[$leg->id] = $booking->shipmentLegs
                ->where('sequence_order', '<', $leg->sequence_order)
                ->contains(fn (OpsShipmentLeg $prev): bool => ! in_array($prev->status, [
                    OpsShipmentLeg::STATUS_HANDED_OVER,
                    OpsShipmentLeg::STATUS_COMPLETED,
                ], true));
        }

        $canDispatchMap = [];
        $canHandoverMap = [];
        $canHandoverDispatchMap = [];
        $canSignEpodMap = [];
        foreach ($booking->shipmentLegs as $leg) {
            $canDispatchMap[$leg->id] = ! $isBookingHalted
                && $profile !== null
                && empty($priorPendingMap[$leg->id])
                && in_array($leg->status, [OpsShipmentLeg::STATUS_PENDING, OpsShipmentLeg::STATUS_ASSIGNED], true)
                && $this->legExecution->canDispatchLeg($leg, $profile);

            $isActiveOrArrived = in_array($leg->status, [OpsShipmentLeg::STATUS_IN_TRANSIT, OpsShipmentLeg::STATUS_ARRIVED_HUB], true);
            $canHandover = ! $isBookingHalted && $profile !== null && $isActiveOrArrived && $this->legExecution->canHandoverLeg($leg, $profile);
            $canHandoverMap[$leg->id] = $canHandover;

            $nextLeg = $booking->shipmentLegs->first(fn (OpsShipmentLeg $item): bool => $item->sequence_order === ($leg->sequence_order + 1));
            $canHandoverDispatchMap[$leg->id] = $canHandover
                && $nextLeg !== null
                && $this->legExecution->canDispatchLeg($nextLeg, $profile);

            $canSignEpodMap[$leg->id] = ! $isBookingHalted
                && $profile !== null
                && $isActiveOrArrived
                && $this->legExecution->canSignEpodForLeg($leg, $profile);
        }

        $rerouteFilters = $request->validate([
            'excluded_hub' => ['nullable', 'string', 'exists:ports,id'],
            'excluded_route' => ['nullable', 'uuid', 'exists:routes,id'],
        ]);
        $recommendations = $request->boolean('reroute') && $user
            ? $reroute->recommend($booking, $rerouteFilters['excluded_hub'] ?? null, $rerouteFilters['excluded_route'] ?? null, 'operator', (string) $user->id)
            : null;

        return view('operator.cargo_bookings.show', [
            'role' => 'operator',
            'profile' => $profile,
            'countryCode' => $countryCode,
            'isOriginCountry' => $isOriginCountry,
            'booking' => $booking,
            'openManifests' => $openManifests,
            'canDispatchMap' => $canDispatchMap,
            'canHandoverMap' => $canHandoverMap,
            'canHandoverDispatchMap' => $canHandoverDispatchMap,
            'canSignEpodMap' => $canSignEpodMap,
            'priorPendingMap' => $priorPendingMap,
            'routeGeometry' => app(RouteGeometryService::class)->buildBookingGeometryPayload($booking, 'detailed'),
            'liveSnapshot' => $this->telemetryCache->buildBookingSnapshot($booking, staff: true),
            'isTerminal' => in_array($booking->cargo_status, BaseMapBuilder::TERMINAL_BOOKING_STATUSES, true),
            'recommendations' => $recommendations,
            'rerouteFilters' => $rerouteFilters,
        ]);
    }

    public function live(string $booking): JsonResponse
    {
        $shipment = $this->scopedBookingsQuery()
            ->with(['shipmentLegs', 'originHub', 'destinationHub', 'route.originPort', 'route.destinationPort'])
            ->findOrFail($booking);

        return response()->json($this->telemetryCache->buildBookingSnapshot($shipment, staff: true));
    }

    public function inspectPickup(Request $request, string $id, ShipmentPickup $pickup)
    {
        $data = $request->validate([
            'pickup_cycle' => $pickup::CYCLE,
            'outcome' => $pickup::OUTCOME,
            'reason' => $pickup::REASON,
        ]);
        $pickup->inspect(Auth::guard('operator')->user(), $id, (int) $data['pickup_cycle'], $data['outcome'], $data['reason'] ?? null);

        return back()->with('success', __('pickup.saved'));
    }

    public function approve(Request $request, string $id)
    {
        $user = Auth::guard('operator')->user();
        $profile = $user?->operatorProfile;

        $validated = $request->validate([
            'customs_channel' => ['required', 'string', Rule::in(['GREEN_CHANNEL', 'YELLOW_CHANNEL', 'RED_CHANNEL'])],
        ]);

        $booking = $this->scopedBookingsQuery()
            ->with(['originHub', 'route.originPort', 'escrowLedger', 'invoices', 'shipmentLegs', 'shipper'])
            ->findOrFail($id);

        $this->authorizeOriginCountry($booking, $profile);

        if ($this->isBookingHaltedOrRefunded($booking)) {
            return back()->with('warning', __('Approval blocked: consignment :tracking is halted, failed, or refunded.', ['tracking' => $booking->tracking_number]));
        }

        if ($booking->cargo_status !== OpsCargoBooking::STATUS_DRAFT) {
            return back()->with('warning', __('Only DRAFT bookings can be approved. Current status: :status.', ['status' => $booking->cargo_status]));
        }

        $customsChannel = $validated['customs_channel'];

        DB::transaction(function () use ($booking, $customsChannel, $profile, $user, $request): void {
            $locked = OpsCargoBooking::query()->lockForUpdate()->findOrFail($booking->id);
            if ($locked->cargo_status !== OpsCargoBooking::STATUS_DRAFT) {
                throw ValidationException::withMessages([
                    'booking' => __('Booking status changed concurrently and is no longer DRAFT.'),
                ]);
            }

            app(CustomsDocumentPrerequisite::class)->assertReady($locked);

            $before = ['cargo_status' => $locked->cargo_status, 'customs_channel' => $locked->customs_channel];
            $locked->update([
                'cargo_status' => OpsCargoBooking::STATUS_BOOKED,
                'customs_channel' => $customsChannel,
                'assigned_operator_id' => $locked->assigned_operator_id ?: $profile?->id,
            ]);

            OpsTrackingEvent::create([
                'cargo_booking_id' => $locked->id,
                'event_type' => 'booking_approved',
                'source' => 'administrative',
                'actor_role' => 'operator',
                'actor_user_id' => $user?->id,
                'event_name' => "Booking Approved by Country Desk (Customs Channel: {$customsChannel})",
                'current_status' => OpsCargoBooking::STATUS_BOOKED,
                'operator_id' => $profile?->id,
                'event_timestamp' => now(),
            ]);

            AuditLogService::record(
                'BOOKING_APPROVED',
                'OpsCargoBooking',
                $locked->id,
                $before,
                ['cargo_status' => OpsCargoBooking::STATUS_BOOKED, 'customs_channel' => $customsChannel],
                $request,
                $user,
                'OPERATOR'
            );
        }, 3);

        WaNotificationService::notifyBookingStatusUpdated($booking->fresh(), "Booking Approved (Customs Channel: {$customsChannel})");

        return back()->with('success', __('Booking :tracking approved successfully.', ['tracking' => $booking->tracking_number]));
    }

    public function reject(Request $request, string $id)
    {
        $user = Auth::guard('operator')->user();
        $profile = $user?->operatorProfile;

        $validated = $request->validate(['reason' => 'required|string|max:500']);

        $booking = $this->scopedBookingsQuery()
            ->with(['originHub', 'route.originPort', 'escrowLedger', 'invoices', 'shipmentLegs', 'shipper'])
            ->findOrFail($id);

        $this->authorizeOriginCountry($booking, $profile);

        if ($this->isBookingHaltedOrRefunded($booking)) {
            return back()->with('warning', __('Rejection blocked: consignment :tracking is already halted, failed, or refunded.', ['tracking' => $booking->tracking_number]));
        }

        if ($booking->cargo_status !== OpsCargoBooking::STATUS_DRAFT) {
            return back()->with('warning', __('Only DRAFT bookings can be rejected through compliance review.'));
        }

        DB::transaction(function () use ($booking, $validated, $profile, $user, $request): void {
            $locked = OpsCargoBooking::query()->lockForUpdate()->findOrFail($booking->id);
            if ($locked->cargo_status !== OpsCargoBooking::STATUS_DRAFT) {
                throw ValidationException::withMessages([
                    'booking' => __('Booking status changed concurrently and is no longer DRAFT.'),
                ]);
            }

            if (AdmLegPayout::where('cargo_booking_id', $locked->id)->whereNotNull('disbursed_at')->exists()) {
                throw ValidationException::withMessages([
                    'booking' => __('Cannot reject a consignment that already has disbursed payouts.'),
                ]);
            }

            $now = now();
            $before = ['cargo_status' => $locked->cargo_status];

            OpsShipmentLeg::where('cargo_booking_id', $locked->id)
                ->whereNotIn('status', [OpsShipmentLeg::STATUS_COMPLETED, OpsShipmentLeg::STATUS_FAILED, OpsShipmentLeg::STATUS_CANCELLED])
                ->update([
                    'status' => OpsShipmentLeg::STATUS_CANCELLED,
                    'manifest_id' => null,
                ]);

            OpsManifestItem::where('cargo_booking_id', $locked->id)
                ->whereHas('manifest', fn ($mq) => $mq->whereIn('status', OpsManifest::LOADING_STATUSES))
                ->delete();

            $escrow = AdmEscrowLedger::where('cargo_booking_id', $locked->id)->lockForUpdate()->first();
            if ($escrow && ! $escrow->isFrozenOrRefunded()) {
                $refundAmount = round((float) $escrow->total_paid_amount, 2);
                $refundRef = 'RFND-'.date('Ymd').'-'.strtoupper(Str::random(6));

                if ($refundAmount > 0 && $locked->shipper_id) {
                    app(CustomerCreditWalletService::class)->credit(
                        $locked->shipper_id,
                        $locked->id,
                        $refundAmount,
                        __('Compliance rejection refund :ref', ['ref' => $refundRef])
                    );
                }

                $escrow->update([
                    'escrow_status' => AdmEscrowLedger::STATUS_REFUNDED,
                    'refunded_amount' => $refundAmount,
                    'demurrage_amount' => 0.00,
                    'refunded_at' => $now,
                    'refund_transaction_ref' => $refundRef,
                ]);

                AdmLegPayout::where('cargo_booking_id', $locked->id)->whereNull('disbursed_at')->delete();
                AdmRevenueSplit::where('cargo_booking_id', $locked->id)->delete();

                $invoice = AdmInvoice::where('cargo_booking_id', $locked->id)
                    ->where('payment_status', AdmInvoice::STATUS_PAID_SETTLED)
                    ->latest('created_at')
                    ->lockForUpdate()
                    ->first();

                if ($invoice) {
                    $invoice->update([
                        'payment_status' => AdmInvoice::STATUS_REFUNDED,
                        'refunded_amount' => $refundAmount,
                        'refunded_at' => $now,
                        'refund_transaction_ref' => $refundRef,
                    ]);

                    PaymentTransaction::create([
                        'id' => Str::uuid()->toString(),
                        'invoice_id' => $invoice->id,
                        'payer_user_id' => $invoice->user_id ?? $locked->shipper_id,
                        'payment_gateway' => 'ESCROW_LEDGER',
                        'payment_channel' => 'CREDIT_WALLET',
                        'transaction_ref' => $refundRef,
                        'amount' => $refundAmount,
                        'payment_status' => PaymentTransaction::STATUS_REFUNDED,
                        'paid_at' => $now,
                        'raw_gateway_payload' => [
                            'reason' => $validated['reason'],
                            'rejected_by_operator_id' => $profile?->id,
                            'refunded_at' => $now->toIso8601String(),
                        ],
                    ]);
                }
            }

            $locked->update(['cargo_status' => OpsCargoBooking::STATUS_CANCELLED]);

            OpsTrackingEvent::create([
                'cargo_booking_id' => $locked->id,
                'event_type' => 'booking_rejected',
                'source' => 'administrative',
                'actor_role' => 'operator',
                'actor_user_id' => $user?->id,
                'event_name' => 'Consignment Rejected by Country Compliance: '.$validated['reason'],
                'current_status' => OpsCargoBooking::STATUS_CANCELLED,
                'operator_id' => $profile?->id,
                'event_timestamp' => $now,
            ]);

            AuditLogService::record(
                'BOOKING_REJECTED',
                'OpsCargoBooking',
                $locked->id,
                $before,
                [
                    'cargo_status' => OpsCargoBooking::STATUS_CANCELLED,
                    'reason' => $validated['reason'],
                    'escrow_status' => $escrow?->escrow_status,
                ],
                $request,
                $user,
                'OPERATOR'
            );
        }, 3);

        WaNotificationService::notifyBookingStatusUpdated(
            $booking->fresh(),
            'Consignment Cancelled by Country Compliance',
            $validated['reason']
        );

        if ($booking->shipper) {
            $booking->shipper->notify(new ShipmentStatusNotification(
                $booking->tracking_number,
                OpsCargoBooking::STATUS_CANCELLED,
                __('Consignment Rejected & Refunded'),
                __('Booking :tracking was rejected by compliance (:reason) and paid funds have been credited to your wallet.', [
                    'tracking' => $booking->tracking_number,
                    'reason' => $validated['reason'],
                ]),
                route('customer.bookings.show', $booking->id, false)
            ));
        }

        return back()->with('warning', __('Booking :tracking has been rejected, legs cancelled, and escrow refunded.', ['tracking' => $booking->tracking_number]));
    }

    public function assignToManifest(Request $request, string $id, ManifestCapacityService $capacity)
    {
        $user = Auth::guard('operator')->user();
        $profile = $user?->operatorProfile;

        $request->merge([
            'container_serial_number' => strtoupper(trim((string) $request->input('container_serial_number'))),
        ]);

        $validated = $request->validate([
            'manifest_id' => 'required|uuid|exists:ops_manifests,id',
            'container_serial_number' => 'required|string|max:20',
            'container_type' => 'required|in:DRY_20FT,DRY_40FT,REEFER_40HC',
        ]);

        $booking = $this->scopedBookingsQuery()
            ->with(['originHub', 'route.originPort', 'escrowLedger', 'invoices', 'shipmentLegs'])
            ->findOrFail($id);

        $this->authorizeOriginCountry($booking, $profile);

        if ($booking->cargo_status === OpsCargoBooking::STATUS_DRAFT) {
            return back()->with('warning', __('Approve this DRAFT consignment before allocating it to a manifest.'));
        }

        if ($this->isBookingHaltedOrRefunded($booking)) {
            return back()->with('warning', __('Manifest allocation blocked: consignment :tracking is halted, failed, or refunded.', ['tracking' => $booking->tracking_number]));
        }

        $isPaid = $booking->invoices->contains('payment_status', AdmInvoice::STATUS_PAID_SETTLED);
        if (! $isPaid) {
            return back()->with('warning', __('Manifest allocation blocked: customer invoice is not PAID_SETTLED.'));
        }

        $manifest = DB::transaction(function () use ($booking, $validated, $capacity, $profile, $user, $request): OpsManifest {
            $manifest = OpsManifest::forOperatorCountry($profile)
                ->with('originPort')
                ->whereIn('status', OpsManifest::LOADING_STATUSES)
                ->lockForUpdate()
                ->findOrFail($validated['manifest_id']);

            if (strtoupper((string) ($manifest->originPort?->country_code ?? '')) !== strtoupper((string) ($profile?->country_code ?? ''))) {
                abort(403, __('Only the origin country desk may load this manifest.'));
            }

            $booking = OpsCargoBooking::paidSettled()
                ->with(['escrowLedger', 'invoices', 'shipmentLegs'])
                ->lockForUpdate()->findOrFail($booking->id);
            if ($booking->cargo_status === OpsCargoBooking::STATUS_DRAFT
                || $booking->cargo_status === 'CUSTOMS_HOLD'
                || $booking->isExecutionHalted() || $booking->escrowLedger?->isFrozenOrRefunded()) {
                throw ValidationException::withMessages([
                    'manifest_id' => __('Only paid and approved consignments can be loaded onto a manifest.'),
                ]);
            }

            if (OpsManifestItem::where('manifest_id', $manifest->id)->where('cargo_booking_id', $booking->id)->exists()) {
                throw ValidationException::withMessages([
                    'manifest_id' => __('Consignment :tracking is already allocated to manifest :manifest.', [
                        'tracking' => $booking->tracking_number,
                        'manifest' => $manifest->manifest_number,
                    ]),
                ]);
            }

            $lockedLegs = OpsShipmentLeg::where('cargo_booking_id', $booking->id)
                ->lockForUpdate()
                ->orderBy('sequence_order')
                ->get();

            $matchingLeg = $lockedLegs->first(fn (OpsShipmentLeg $leg): bool => $leg->manifest_id === null
                && in_array($leg->status, [OpsShipmentLeg::STATUS_PENDING, OpsShipmentLeg::STATUS_ASSIGNED], true)
                && $leg->from_hub_id === $manifest->origin_port_id
                && $leg->to_hub_id === $manifest->destination_port_id
                && (! $manifest->transport_mode || $leg->transport_mode === $manifest->transport_mode));

            if (! $matchingLeg) {
                throw ValidationException::withMessages([
                    'manifest_id' => __('No unassigned shipment leg on :tracking matches manifest :manifest corridor and transport mode.', [
                        'tracking' => $booking->tracking_number,
                        'manifest' => $manifest->manifest_number,
                    ]),
                ]);
            }

            $capacity->assertLoadable($manifest, $booking, $matchingLeg);

            OpsManifestItem::firstOrCreate(
                [
                    'manifest_id' => $manifest->id,
                    'shipment_leg_id' => $matchingLeg->id,
                ],
                [
                    'cargo_booking_id' => $booking->id,
                    'container_serial_number' => $validated['container_serial_number'],
                    'container_type' => $validated['container_type'],
                    'seal_number' => 'PENDING_SEAL',
                ]
            );

            app(ManifestSchedule::class)->allocate($matchingLeg, $manifest, $user);

            app(EscrowSettlementService::class)->syncFromLegProgress($booking, $matchingLeg->fresh());

            AuditLogService::record(
                'MANIFEST_ITEM_ALLOCATED',
                'OpsManifest',
                $manifest->id,
                null,
                [
                    'cargo_booking_id' => $booking->id,
                    'shipment_leg_id' => $matchingLeg->id,
                    'container_serial_number' => $validated['container_serial_number'],
                ],
                $request,
                $user,
                'OPERATOR'
            );

            return $manifest;
        }, 3);

        return back()->with('success', __('Consignment allocated to container :serial on manifest :manifest.', [
            'serial' => $validated['container_serial_number'],
            'manifest' => $manifest->manifest_number,
        ]));
    }

    public function downloadLabel(string $id, ShipmentDocumentGenerator $generator): Response
    {
        $booking = $this->scopedBookingsQuery()->findOrFail($id);
        abort_if($booking->isExecutionHalted() || $booking->cargo_status === 'CUSTOMS_HOLD' || $booking->escrowLedger?->isFrozenOrRefunded(), 404);
        $binary = $generator->renderShippingLabelPdf($booking);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$generator->shippingLabelFilename($booking).'"',
        ]);
    }
}
