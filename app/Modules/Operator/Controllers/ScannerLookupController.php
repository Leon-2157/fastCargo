<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Operator\Services\LegExecutionService;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Services\ManifestCapacityService;
use App\Modules\Shared\Services\ShipmentPickup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ScannerLookupController extends Controller
{
    public function __construct(
        private readonly LegExecutionService $legExecution,
        private readonly ManifestCapacityService $capacity,
    ) {}

    public function lookup(Request $request, ShipmentPickup $pickup): JsonResponse
    {
        $profile = Auth::guard('operator')->user()?->operatorProfile;
        if (! $profile || ! filled($profile->country_code)) {
            return response()->json(['success' => false, 'message' => __('Operator country profile missing.')], 403);
        }

        $rawCode = trim((string) $request->query('code', ''));
        if ($rawCode === '') {
            return response()->json(['success' => false, 'message' => __('Waybill code is required.')], 422);
        }

        // Extract tracking number when scanning a full /track/{tracking_number} QR URL.
        $code = $rawCode;
        if (str_contains($rawCode, '/track/')) {
            $path = (string) parse_url($rawCode, PHP_URL_PATH);
            $segments = array_values(array_filter(explode('/', $path)));
            $code = (string) end($segments);
        }
        $code = strtoupper(trim($code));

        $booking = OpsCargoBooking::with([
            'originHub',
            'destinationHub',
            'invoices',
            'escrowLedger',
            'shipmentLegs.fromHub',
            'shipmentLegs.toHub',
        ])->where('tracking_number', $code)->first();

        if (! $booking) {
            return response()->json(['success' => false, 'message' => __('Waybill :code not found.', ['code' => $code])], 404);
        }

        $countryCode = strtoupper((string) $profile->country_code);
        $inCountryScope = OpsCargoBooking::query()
            ->forOperatorCountry($profile)
            ->whereKey($booking->id)
            ->exists();

        if (! $inCountryScope) {
            return response()->json([
                'success' => false,
                'message' => __('Waybill :code is outside country scope :country.', ['code' => $code, 'country' => $countryCode]),
            ], 403);
        }

        $scopedLegs = $booking->shipmentLegs->filter(
            fn (OpsShipmentLeg $leg): bool => strtoupper((string) ($leg->fromHub?->country_code ?? '')) === $countryCode
                || strtoupper((string) ($leg->toHub?->country_code ?? '')) === $countryCode
                || $leg->assigned_operator_id === $profile->id
        )->values();

        if ($scopedLegs->isEmpty()) {
            $scopedLegs = $booking->shipmentLegs->values();
        }

        $activeLeg = $scopedLegs->first(fn (OpsShipmentLeg $l): bool => $l->status !== OpsShipmentLeg::STATUS_COMPLETED) ?? $scopedLegs->first();
        $isPaid = $booking->invoices->contains('payment_status', AdmInvoice::STATUS_PAID_SETTLED);
        $isHalted = $booking->isExecutionHalted()
            || (bool) $booking->escrowLedger?->isFrozenOrRefunded()
            || $booking->shipmentLegs->contains('status', OpsShipmentLeg::STATUS_FAILED);
        $blockedReason = null;
        if ($isHalted) {
            $blockedReason = __('Actions are locked because this consignment is completed, halted, or frozen (:status).', ['status' => $booking->cargo_status]);
        } elseif (! $isPaid) {
            $blockedReason = __('Actions are locked until customer payment reaches PAID SETTLED.');
        }

        $actions = [];

        if ($isPaid && ! $isHalted && $booking->pickupState() === 'READY_FOR_PICKUP'
            && $pickup->canInspect($booking, Auth::guard('operator')->user())) {
            $actions[] = [
                'key' => 'pickup',
                'label' => __('pickup.title'),
                'method' => 'GET',
                'url' => route('operator.bookings.show', $booking->id, false),
            ];
        }

        if ($activeLeg && $isPaid && ! $isHalted) {
            if (in_array($activeLeg->status, [OpsShipmentLeg::STATUS_IN_TRANSIT, OpsShipmentLeg::STATUS_ARRIVED_HUB], true) && $this->legExecution->canHandoverLeg($activeLeg, $profile)) {
                if ($activeLeg->leg_type === OpsShipmentLeg::TYPE_LAST_MILE) {
                    $actions[] = [
                        'key' => 'epod',
                        'label' => __('Sign e-POD'),
                        'method' => 'GET',
                        'url' => route('operator.epod.form', $booking->id, false),
                    ];
                } else {
                    $actions[] = [
                        'key' => 'receive',
                        'label' => __('Confirm Receive & Handover'),
                        'method' => 'POST',
                        'url' => route('operator.legs.handover', $activeLeg->id, false),
                    ];

                    $nextLeg = $booking->shipmentLegs->first(
                        fn (OpsShipmentLeg $item): bool => $item->sequence_order === ($activeLeg->sequence_order + 1)
                    );
                    if ($nextLeg && $this->legExecution->canDispatchLeg($nextLeg, $profile)) {
                        $actions[] = [
                            'key' => 'handover_dispatch',
                            'label' => __('Confirm & Dispatch Leg #:seq', ['seq' => $nextLeg->sequence_order]),
                            'method' => 'POST',
                            'url' => route('operator.legs.handover-dispatch', $activeLeg->id, false),
                        ];
                    }
                }
            } elseif (
                $activeLeg->leg_type === OpsShipmentLeg::TYPE_LAST_MILE
                && in_array($activeLeg->status, [OpsShipmentLeg::STATUS_IN_TRANSIT, OpsShipmentLeg::STATUS_ARRIVED_HUB], true)
                && $this->legExecution->canSignEpodForLeg($activeLeg, $profile)
            ) {
                $actions[] = [
                    'key' => 'epod',
                    'label' => __('Sign e-POD'),
                    'method' => 'GET',
                    'url' => route('operator.epod.form', $booking->id, false),
                ];
            }

            $priorUnfinished = $booking->shipmentLegs
                ->where('sequence_order', '<', $activeLeg->sequence_order)
                ->contains(fn (OpsShipmentLeg $prev): bool => ! in_array($prev->status, [
                    OpsShipmentLeg::STATUS_HANDED_OVER,
                    OpsShipmentLeg::STATUS_COMPLETED,
                ], true));

            $canDispatchActive = in_array($activeLeg->status, [OpsShipmentLeg::STATUS_PENDING, OpsShipmentLeg::STATUS_ASSIGNED], true)
                && ! $priorUnfinished
                && $this->legExecution->canDispatchLeg($activeLeg, $profile);

            if ($canDispatchActive && $booking->hasPickupOrLegacyProgress()) {
                $actions[] = [
                    'key' => 'dispatch',
                    'label' => __('Dispatch Leg #:seq', ['seq' => $activeLeg->sequence_order]),
                    'method' => 'POST',
                    'url' => route('operator.legs.dispatch', $activeLeg->id, false),
                ];
            }

            if (
                $activeLeg->manifest_id === null
                && ! $activeLeg->isLocalDeliveryStep()
                && $canDispatchActive
                && $activeLeg->from_hub_id
                && $activeLeg->to_hub_id
            ) {
                $isHazmat = in_array(strtoupper((string) $booking->cargo_type), ['HAZMAT', 'DANGEROUS_GOODS'], true);
                $candidates = OpsManifest::forOperatorCountry($profile)
                    ->where('origin_port_id', $activeLeg->from_hub_id)
                    ->where('destination_port_id', $activeLeg->to_hub_id)
                    ->whereIn('status', OpsManifest::LOADING_STATUSES)
                    ->where(fn ($q) => $q->whereNull('cut_off_at')->orWhere('cut_off_at', '>', now()))
                    ->when($activeLeg->transport_mode, fn ($q, $mode) => $q->where(fn ($mq) => $mq->whereNull('transport_mode')->orWhere('transport_mode', $mode)))
                    ->when($isHazmat, fn ($q) => $q->where('segregation_type', 'HAZMAT_CERTIFIED'))
                    ->orderBy('departure_eta')
                    ->get();

                $matchingManifest = $candidates->first(function (OpsManifest $candidate) use ($booking, $activeLeg): bool {
                    try {
                        $this->capacity->assertLoadable($candidate, $booking, $activeLeg);

                        return true;
                    } catch (ValidationException) {
                        return false;
                    }
                });

                if ($matchingManifest) {
                    $actions[] = [
                        'key' => 'assign_manifest',
                        'label' => __('Assign to :manifest', ['manifest' => $matchingManifest->manifest_number]),
                        'method' => 'POST',
                        'url' => route('operator.legs.bulk-action', [], false),
                        'payload' => [
                            'action' => 'assign_manifest',
                            'leg_ids' => [$activeLeg->id],
                            'manifest_id' => $matchingManifest->id,
                        ],
                    ];
                }
            }
        }

        return response()->json([
            'success' => true,
            'booking' => [
                'id' => $booking->id,
                'tracking_number' => $booking->tracking_number,
                'cargo_status' => $booking->cargo_status,
                'service_tier' => $booking->service_tier,
                'weight_kg' => (float) $booking->total_weight_kg,
                'corridor' => ($booking->origin_hub_id ?? '-').' -> '.($booking->destination_hub_id ?? '-'),
                'detail_url' => route('operator.bookings.show', $booking->id, false),
                'is_paid' => $isPaid,
                'is_halted' => $isHalted,
            ],
            'active_leg' => $activeLeg ? [
                'id' => $activeLeg->id,
                'sequence_order' => $activeLeg->sequence_order,
                'leg_type' => $activeLeg->leg_type,
                'transport_mode' => $activeLeg->transport_mode,
                'status' => $activeLeg->status,
                'segment' => ($activeLeg->from_hub_id ?? 'PIN').' -> '.($activeLeg->to_hub_id ?? 'PIN'),
            ] : null,
            'blocked_reason' => $blockedReason,
            'actions' => $actions,
        ]);
    }
}
