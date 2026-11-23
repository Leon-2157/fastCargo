<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Operator\Services\LegExecutionService;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsShipmentLeg;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class ScannerLookupController extends Controller
{
    public function __construct(private readonly LegExecutionService $legExecution) {}

    public function lookup(Request $request): JsonResponse
    {
        $profile = Auth::guard('operator')->user()?->operatorProfile;
        if (! $profile || ! $profile->assigned_hub_id) {
            return response()->json(['success' => false, 'message' => 'Operator hub profile missing.'], 403);
        }

        $rawCode = trim((string) $request->query('code', ''));
        if ($rawCode === '') {
            return response()->json(['success' => false, 'message' => 'Waybill code is required.'], 422);
        }

        // Extract tracking number when scanning a full /track/{tracking_number} QR URL.
        $code = $rawCode;
        if (str_contains($rawCode, '/track/')) {
            $path = (string) parse_url($rawCode, PHP_URL_PATH);
            $segments = array_values(array_filter(explode('/', $path)));
            $code = (string) end($segments);
        }
        $code = strtoupper(trim($code));

        $hubId = $profile->assigned_hub_id;
        $booking = OpsCargoBooking::with([
            'originHub',
            'destinationHub',
            'invoices',
            'shipmentLegs.fromHub',
            'shipmentLegs.toHub',
        ])->where('tracking_number', $code)->first();

        if (! $booking) {
            return response()->json(['success' => false, 'message' => "Waybill {$code} not found."], 404);
        }

        $hubLegs = $booking->shipmentLegs->filter(
            fn (OpsShipmentLeg $leg): bool => $leg->from_hub_id === $hubId || $leg->to_hub_id === $hubId || $leg->assigned_operator_id === $profile->id
        )->values();

        if ($hubLegs->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => "Waybill {$code} has no active leg scoped to hub {$hubId}.",
            ], 403);
        }

        $activeLeg = $hubLegs->first(fn (OpsShipmentLeg $l): bool => $l->status !== OpsShipmentLeg::STATUS_COMPLETED) ?? $hubLegs->first();
        $isPaid = $booking->invoices->contains('payment_status', AdmInvoice::STATUS_PAID_SETTLED);
        $actions = [];

        if ($activeLeg) {
            if (in_array($activeLeg->status, [OpsShipmentLeg::STATUS_IN_TRANSIT, OpsShipmentLeg::STATUS_ARRIVED_HUB], true) && $this->legExecution->canHandoverLeg($activeLeg, $profile)) {
                if ($activeLeg->leg_type === OpsShipmentLeg::TYPE_LAST_MILE) {
                    $actions[] = [
                        'key' => 'epod',
                        'label' => 'Sign e-POD',
                        'method' => 'GET',
                        'url' => route('operator.epod.form', $booking->id, false),
                    ];
                } else {
                    $actions[] = [
                        'key' => 'receive',
                        'label' => 'Confirm Receive & Handover',
                        'method' => 'POST',
                        'url' => route('operator.legs.handover', $activeLeg->id, false),
                    ];
                }
            }

            if ($isPaid && in_array($activeLeg->status, [OpsShipmentLeg::STATUS_PENDING, OpsShipmentLeg::STATUS_ASSIGNED], true) && $this->legExecution->canDispatchLeg($activeLeg, $profile)) {
                $actions[] = [
                    'key' => 'dispatch',
                    'label' => 'Dispatch Leg #'.$activeLeg->sequence_order,
                    'method' => 'POST',
                    'url' => route('operator.legs.dispatch', $activeLeg->id, false),
                ];
            }

            if ($activeLeg->manifest_id === null && in_array($activeLeg->status, [OpsShipmentLeg::STATUS_PENDING, OpsShipmentLeg::STATUS_ASSIGNED], true)) {
                $matchingManifest = OpsManifest::forOperatorHub($profile)
                    ->where('origin_port_id', $activeLeg->from_hub_id)
                    ->where('destination_port_id', $activeLeg->to_hub_id)
                    ->where('status', OpsManifest::STATUS_PREPARING)
                    ->first();

                if ($matchingManifest) {
                    $actions[] = [
                        'key' => 'assign_manifest',
                        'label' => "Assign to {$matchingManifest->manifest_number}",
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
            ],
            'active_leg' => $activeLeg ? [
                'id' => $activeLeg->id,
                'sequence_order' => $activeLeg->sequence_order,
                'leg_type' => $activeLeg->leg_type,
                'transport_mode' => $activeLeg->transport_mode,
                'status' => $activeLeg->status,
                'segment' => ($activeLeg->from_hub_id ?? 'PIN').' -> '.($activeLeg->to_hub_id ?? 'PIN'),
            ] : null,
            'actions' => $actions,
        ]);
    }
}
