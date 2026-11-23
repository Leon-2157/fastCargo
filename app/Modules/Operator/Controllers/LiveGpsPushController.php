<?php

namespace App\Modules\Operator\Controllers;

use App\Events\FleetLocationUpdated;
use App\Modules\Operator\Services\Legs\LegAuthorizationGuard;
use App\Modules\Shared\Models\OpsFleetTelemetry;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Throwable;

class LiveGpsPushController extends Controller
{
    public function __construct(
        private readonly LegAuthorizationGuard $guard,
        private readonly LiveTelemetryCacheService $telemetryCache,
    ) {}

    public function push(Request $request, string $legId): JsonResponse
    {
        $actor = Auth::guard('operator')->user()?->operatorProfile;
        if (! $actor) {
            abort(403, 'Operator profile missing.');
        }

        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'speed_knots' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'heading_degrees' => ['nullable', 'numeric', 'min:0', 'max:360'],
        ]);

        $leg = OpsShipmentLeg::with(['cargoBooking', 'fromHub', 'toHub', 'manifest'])->findOrFail($legId);
        $booking = $leg->cargoBooking;
        if (! $booking) {
            return response()->json(['success' => false, 'message' => 'Booking not found for leg.'], 404);
        }

        $canAccess = $this->guard->canDispatchLeg($leg, $actor) || $this->guard->canHandoverLeg($leg, $actor);
        if (! $canAccess) {
            abort(403, 'You are not authorized to broadcast GPS for this leg.');
        }

        if ($leg->status !== OpsShipmentLeg::STATUS_IN_TRANSIT) {
            return response()->json([
                'success' => false,
                'message' => 'Live GPS push is only permitted for IN_TRANSIT legs.',
            ], 422);
        }

        $now = now();
        $lat = (float) $validated['latitude'];
        $lng = (float) $validated['longitude'];
        $speed = (float) ($validated['speed_knots'] ?? 0);
        $heading = (float) ($validated['heading_degrees'] ?? 0);

        $telemetry = OpsFleetTelemetry::create([
            'manifest_id' => $leg->manifest_id,
            'device_id' => 'LIVE-OP-'.strtoupper(substr((string) $actor->id, 0, 8)),
            'latitude' => $lat,
            'longitude' => $lng,
            'speed_knots' => $speed,
            'heading_degrees' => $heading,
            'recorded_at' => $now,
        ]);

        $corridor = ($leg->from_hub_id ?? 'PIN').' -> '.($leg->to_hub_id ?? 'PIN');
        $carrierName = $leg->manifest?->vessel_or_vehicle_name ?? 'Field Unit GPS';
        $isLocal = $leg->isLocalDeliveryStep();

        $this->telemetryCache->recordLegStep($leg, [
            'cargo_booking_id' => $booking->id,
            'tracking_number' => $booking->tracking_number,
            'leg_id' => $leg->id,
            'sequence_order' => $leg->sequence_order,
            'leg_type' => $leg->leg_type,
            'transport_mode' => $leg->transport_mode,
            'carrier_name' => $carrierName,
            'corridor' => $corridor,
            'latitude' => $lat,
            'longitude' => $lng,
            'masked_latitude' => $isLocal ? (float) ($leg->fromHub?->latitude ?? $lat) : $lat,
            'masked_longitude' => $isLocal ? (float) ($leg->fromHub?->longitude ?? $lng) : $lng,
            'is_local_delivery' => $isLocal,
            'speed_knots' => $speed,
            'heading_degrees' => $heading,
            'status' => OpsShipmentLeg::STATUS_IN_TRANSIT,
            'recorded_at' => $now->toIso8601String(),
        ]);

        try {
            broadcast(new FleetLocationUpdated($telemetry, [
                'cargo_booking_id' => $booking->id,
                'leg_id' => $leg->id,
                'leg_type' => $leg->leg_type,
                'transport_mode' => $leg->transport_mode,
                'carrier_name' => $carrierName,
                'corridor' => $corridor,
                'status' => OpsShipmentLeg::STATUS_IN_TRANSIT,
            ]));
        } catch (Throwable) {
        }

        return response()->json([
            'success' => true,
            'telemetry_id' => $telemetry->id,
            'recorded_at' => $now->toIso8601String(),
        ]);
    }
}
