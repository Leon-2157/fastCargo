<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Operator\Services\Legs\LegAuthorizationGuard;
use App\Modules\Operator\Services\Legs\LegTransitionCoordinator;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsManifestItem;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\DeliveryPreferenceService;
use App\Modules\Shared\Services\ManifestCapacityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BulkLegActionController extends Controller
{
    public function __construct(
        private readonly LegAuthorizationGuard $guard,
        private readonly LegTransitionCoordinator $coordinator,
        private readonly ManifestCapacityService $capacity,
    ) {}

    public function handle(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'string', 'in:assign_manifest,mark_received,dispatch_batch'],
            'leg_ids' => ['required', 'array', 'min:1'],
            'leg_ids.*' => ['required', 'uuid', 'exists:ops_shipment_legs,id'],
            'manifest_id' => ['nullable', 'uuid', 'exists:ops_manifests,id'],
        ]);

        $actor = Auth::guard('operator')->user()?->operatorProfile;
        if (! $actor) {
            abort(403, 'Operator profile missing.');
        }

        $action = $validated['action'];
        $legIds = array_values(array_unique($validated['leg_ids']));
        $dispatchedLegs = [];

        DB::transaction(function () use ($request, $action, $legIds, $validated, $actor, &$dispatchedLegs): void {
            $manifest = null;
            if ($action === 'assign_manifest') {
                if (empty($validated['manifest_id'])) {
                    throw ValidationException::withMessages(['manifest_id' => 'Manifest selection is required for assign_manifest.']);
                }
                $manifest = OpsManifest::forOperatorHub($actor)->lockForUpdate()->findOrFail($validated['manifest_id']);
            }

            $legs = OpsShipmentLeg::with(['cargoBooking.invoices', 'cargoBooking.escrowLedger', 'cargoBooking.shipmentLegs', 'fromHub', 'toHub', 'manifest'])
                ->whereIn('id', $legIds)
                ->lockForUpdate()
                ->get();

            if ($legs->count() !== count($legIds)) {
                throw ValidationException::withMessages(['leg_ids' => 'One or more shipment legs could not be locked.']);
            }

            foreach ($legs as $leg) {
                $booking = $leg->cargoBooking;
                if (! $booking) {
                    throw ValidationException::withMessages(['leg_ids' => "Missing booking for leg {$leg->id}."]);
                }

                $before = ['status' => $leg->status, 'manifest_id' => $leg->manifest_id];

                if ($action === 'assign_manifest') {
                    $this->guard->authorizeOriginActor($leg, $actor);
                    if ($leg->from_hub_id !== $manifest->origin_port_id || $leg->to_hub_id !== $manifest->destination_port_id) {
                        throw ValidationException::withMessages([
                            'manifest_id' => "Waybill {$booking->tracking_number} leg corridor does not match manifest {$manifest->manifest_number}.",
                        ]);
                    }
                    if ($this->guard->isExecutionBlocked($booking)) {
                        throw ValidationException::withMessages(['manifest' => 'This shipment is halted and cannot be loaded.']);
                    }
                    $this->capacity->assertLoadable($manifest, $booking, $leg);
                    OpsManifestItem::firstOrCreate(
                        ['manifest_id' => $manifest->id, 'shipment_leg_id' => $leg->id],
                        [
                            'cargo_booking_id' => $booking->id,
                            'container_serial_number' => 'BATCH-'.strtoupper(substr($booking->tracking_number, -4)),
                            'container_type' => $booking->cargo_type === 'REEFER_PERISHABLE' ? 'REEFER_40HC' : 'DRY_20FT',
                            'seal_number' => 'PENDING_SEAL',
                        ]
                    );
                    $leg->update([
                        'manifest_id' => $manifest->id,
                        'status' => $leg->status === OpsShipmentLeg::STATUS_PENDING ? OpsShipmentLeg::STATUS_ASSIGNED : $leg->status,
                    ]);
                } elseif ($action === 'mark_received') {
                    $this->guard->assertHandoverPreconditions($leg, $booking, $actor);
                    $now = now();
                    $coords = $this->coordinator->resolveDestinationCoordinates($leg, $booking);
                    $leg->update([
                        'status' => OpsShipmentLeg::STATUS_ARRIVED_HUB,
                        'arrived_at' => $leg->arrived_at ?? $now,
                        'arrived_at_hub_at' => $leg->arrived_at_hub_at ?? $leg->arrived_at ?? $now,
                        'assigned_operator_id' => $actor->id,
                    ]);
                    app(DeliveryPreferenceService::class)->reachedDestination($leg);
                    $this->coordinator->recordTrackingEvent(
                        $booking,
                        "Leg #{$leg->sequence_order} ({$leg->leg_type}) marked received at ".($leg->toHub?->name ?? $leg->to_hub_id),
                        OpsShipmentLeg::STATUS_ARRIVED_HUB,
                        $coords['lat'],
                        $coords['lng'],
                        $actor->id,
                        $now
                    );
                } else {
                    $this->guard->assertDispatchPreconditions($leg, $booking, $actor);
                    $this->coordinator->startLegInternal($leg, $booking, $actor, 'batch-dispatched');
                    $dispatchedLegs[] = [$leg->fresh(['cargoBooking', 'fromHub', 'toHub', 'manifest']), $booking];
                }

                $freshLeg = $leg->fresh();
                AuditLogService::record(
                    'BULK_LEG_'.strtoupper($action),
                    'OpsShipmentLeg',
                    $leg->id,
                    $before,
                    ['status' => $freshLeg->status, 'manifest_id' => $freshLeg->manifest_id, 'tracking_number' => $booking->tracking_number],
                    $request
                );
            }
        });

        foreach ($dispatchedLegs as [$freshLeg, $booking]) {
            $mode = strtoupper((string) ($freshLeg->transport_mode ?: OpsShipmentLeg::MODE_SEA));
            $steps = (int) config("telemetry.mode_steps.{$mode}", 10);
            $delayMs = (int) config("telemetry.mode_step_delay_ms.{$mode}", 1000);
            $this->coordinator->broadcastInitialTelemetry($freshLeg, $booking, $steps);
            $this->coordinator->queueStep($freshLeg->id, 1, $steps, true, $delayMs);
        }

        $message = 'Bulk action '.str_replace('_', ' ', $action).' completed for '.count($legIds).' leg(s).';

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'processed' => count($legIds), 'message' => $message]);
        }

        return back()->with('success', $message);
    }
}
