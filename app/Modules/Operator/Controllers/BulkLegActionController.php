<?php

namespace App\Modules\Operator\Controllers;

use App\Jobs\DispatchLegTelemetryJob;
use App\Modules\Operator\Services\LegExecutionService;
use App\Modules\Operator\Services\Legs\LegAuthorizationGuard;
use App\Modules\Operator\Services\Legs\LegTransitionCoordinator;
use App\Modules\Operator\Services\ManifestSchedule;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsManifestItem;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Services\AuditLogService;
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
        private readonly LegExecutionService $legExecution,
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
            abort(403, __('Operator profile missing.'));
        }

        $action = $validated['action'];
        $legIds = array_values(array_unique($validated['leg_ids']));

        if ($action === 'assign_manifest' && empty($validated['manifest_id'])) {
            throw ValidationException::withMessages([
                'manifest_id' => __('Please select a preparing manifest before assigning.'),
            ]);
        }

        $legs = OpsShipmentLeg::with([
            'cargoBooking.invoices',
            'cargoBooking.escrowLedger',
            'cargoBooking.shipmentLegs',
            'fromHub',
            'toHub',
            'manifest',
        ])
            ->whereIn('id', $legIds)
            ->orderBy('sequence_order')
            ->get();

        if ($legs->count() !== count($legIds)) {
            throw ValidationException::withMessages([
                'leg_ids' => __('One or more shipment legs could not be found.'),
            ]);
        }

        foreach ($legs as $authLeg) {
            if ($action === 'mark_received') {
                $this->guard->authorizeDestinationActor($authLeg, $actor);
            } else {
                $this->guard->authorizeOriginActor($authLeg, $actor);
            }
        }

        $manifest = null;
        if ($action === 'assign_manifest') {
            $manifest = OpsManifest::forOperatorCountry($actor)->with('originPort')->findOrFail($validated['manifest_id']);
            abort_unless($manifest->originPort?->country_code === strtoupper($actor->country_code), 403, __('Only the origin country desk may load this manifest.'));
        }

        $succeededCount = 0;
        $skippedReasons = [];
        $dispatchedLegs = [];

        foreach ($legs as $candidateLeg) {
            $label = ($candidateLeg->cargoBooking?->tracking_number ?? $candidateLeg->id).' (#'.$candidateLeg->sequence_order.')';
            $dispatchedTuple = null;

            try {
                DB::transaction(function () use ($request, $action, $candidateLeg, $manifest, $actor, &$dispatchedTuple): void {
                    $lockedManifest = $manifest ? OpsManifest::query()->lockForUpdate()->findOrFail($manifest->id) : null;
                    $booking = OpsCargoBooking::with(['invoices', 'escrowLedger', 'shipmentLegs'])
                        ->lockForUpdate()->find($candidateLeg->cargo_booking_id);
                    if (! $booking) {
                        throw ValidationException::withMessages([
                            'leg_ids' => __('Missing booking record for this leg.'),
                        ]);
                    }
                    $leg = $booking->shipmentLegs()->with(['fromHub', 'toHub', 'manifest'])
                        ->lockForUpdate()->findOrFail($candidateLeg->id);
                    $leg->setRelation('cargoBooking', $booking);

                    $before = ['status' => $leg->status, 'manifest_id' => $leg->manifest_id];

                    if ($action === 'assign_manifest') {
                        $this->guard->authorizeOriginActor($leg, $actor);
                        $isPaid = $booking->invoices->contains('payment_status', AdmInvoice::STATUS_PAID_SETTLED);
                        if (! $isPaid) {
                            throw ValidationException::withMessages([
                                'payment_status' => __('Invoice must be settled before assigning to a manifest.'),
                            ]);
                        }
                        if ($this->guard->isExecutionBlocked($booking) || $this->guard->isCustomsHeld($leg, $booking)
                            || $booking->cargo_status === OpsCargoBooking::STATUS_DRAFT) {
                            throw ValidationException::withMessages([
                                'manifest' => __('Shipment is halted or frozen and cannot be loaded.'),
                            ]);
                        }
                        if ($leg->manifest_id !== null || $lockedManifest->manifestItems()->where('cargo_booking_id', $booking->id)->exists()) {
                            throw ValidationException::withMessages([
                                'manifest_id' => __('This shipment leg is already assigned to a manifest.'),
                            ]);
                        }
                        if ($leg->from_hub_id !== $lockedManifest->origin_port_id || $leg->to_hub_id !== $lockedManifest->destination_port_id) {
                            throw ValidationException::withMessages([
                                'manifest_id' => __('Leg corridor does not match manifest :manifest.', ['manifest' => $lockedManifest->manifest_number]),
                            ]);
                        }
                        $this->capacity->assertLoadable($lockedManifest, $booking, $leg);
                        OpsManifestItem::firstOrCreate(
                            ['manifest_id' => $lockedManifest->id, 'shipment_leg_id' => $leg->id],
                            [
                                'cargo_booking_id' => $booking->id,
                                'container_serial_number' => 'BATCH-'.strtoupper(substr($booking->tracking_number, -4)),
                                'container_type' => $booking->cargo_type === 'REEFER_PERISHABLE' ? 'REEFER_40HC' : 'DRY_20FT',
                                'seal_number' => 'PENDING_SEAL',
                            ]
                        );
                        app(ManifestSchedule::class)->allocate($leg, $lockedManifest, $actor->user);
                    } elseif ($action === 'mark_received') {
                        $this->legExecution->confirmHandover($leg, $actor);
                    } else {
                        $this->guard->assertDispatchPreconditions($leg, $booking, $actor);
                        $this->coordinator->startLegInternal($leg, $booking, $actor, 'batch-dispatched');
                        $dispatchedTuple = [$leg->fresh(['cargoBooking', 'fromHub', 'toHub', 'manifest']), $booking];
                    }

                    $freshLeg = $leg->fresh();
                    AuditLogService::record(
                        'BULK_LEG_'.strtoupper($action),
                        'OpsShipmentLeg',
                        $leg->id,
                        $before,
                        ['status' => $freshLeg->status, 'manifest_id' => $freshLeg->manifest_id, 'tracking_number' => $booking->tracking_number],
                        $request,
                        $actor->user,
                        'OPERATOR'
                    );
                });

                $succeededCount++;
                if ($dispatchedTuple !== null) {
                    $dispatchedLegs[] = $dispatchedTuple;
                }
            } catch (ValidationException $e) {
                $reason = (string) collect($e->errors())->flatten()->first();
                $skippedReasons[] = $label.': '.($reason !== '' ? $reason : __('Not eligible for this action.'));
            }
        }

        foreach ($dispatchedLegs as [$freshLeg, $booking]) {
            $this->coordinator->broadcastInitialTelemetry($freshLeg, $booking);
            DispatchLegTelemetryJob::queueCompletion($freshLeg);
        }

        $skippedCount = count($skippedReasons);
        $summaryParams = [
            'succeeded' => $succeededCount,
            'skipped' => $skippedCount,
            'reasons' => implode('; ', $skippedReasons),
        ];

        $partialMessageKey = ':succeeded succeeded, :skipped skipped: :reasons';
        $successMessageKey = ':succeeded leg(s) processed successfully.';

        if ($succeededCount === 0 && $skippedCount > 0) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'processed' => 0,
                    'skipped' => $skippedCount,
                    'skipped_reasons' => $skippedReasons,
                    'message' => __($partialMessageKey, $summaryParams),
                ], 422);
            }

            return back()->with('error', __($partialMessageKey, $summaryParams));
        }

        if ($skippedCount > 0) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'processed' => $succeededCount,
                    'skipped' => $skippedCount,
                    'skipped_reasons' => $skippedReasons,
                    'message' => __($partialMessageKey, $summaryParams),
                ]);
            }

            return back()->with('warning', __($partialMessageKey, $summaryParams));
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'processed' => $succeededCount,
                'skipped' => 0,
                'message' => __($successMessageKey, $summaryParams),
            ]);
        }

        return back()->with('success', __($successMessageKey, $summaryParams));
    }
}
