<?php

namespace App\Modules\Operator\Controllers;

use App\Events\FleetLocationUpdated;
use App\Jobs\DispatchLegTelemetryJob;
use App\Modules\Operator\Services\Legs\LegAuthorizationGuard;
use App\Modules\Shared\Models\OpsFleetTelemetry;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\Services\ShipmentGps;
use App\Modules\Shared\Services\Maps\BaseMapBuilder;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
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
            abort(403, __('Operator profile missing.'));
        }

        $validated = $request->validate([
            'measured_at_ms' => ['nullable', 'integer', 'min:1'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'speed_knots' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'heading_degrees' => ['nullable', 'numeric', 'min:0', 'max:360'],
        ]);

        $leg = OpsShipmentLeg::with(['cargoBooking.shipmentLegs', 'cargoBooking.escrowLedger', 'fromHub', 'toHub', 'manifest'])
            ->whereHas('cargoBooking', fn ($query) => $query->paidSettled())->findOrFail($legId);
        $booking = $leg->cargoBooking;
        if (! $booking) {
            return response()->json(['success' => false, 'message' => __('Booking not found for leg.')], 404);
        }

        $canAccess = $this->guard->canDispatchLeg($leg, $actor) || $this->guard->canHandoverLeg($leg, $actor);
        if (! $canAccess) {
            abort(403, __('You are not authorized to broadcast GPS for this leg.'));
        }
        abort_if($this->guard->isExecutionBlocked($booking) || $this->guard->isCustomsHeld($leg, $booking), 422, __('GPS updates are paused while this shipment is held.'));

        if ($leg->status !== OpsShipmentLeg::STATUS_IN_TRANSIT) {
            return response()->json([
                'success' => false,
                'message' => __('Live GPS push is only permitted for IN_TRANSIT legs.'),
            ], 422);
        }

        $now = now();
        $lat = (float) $validated['latitude'];
        $lng = (float) $validated['longitude'];
        $speed = (float) ($validated['speed_knots'] ?? 0);
        $heading = (float) ($validated['heading_degrees'] ?? 0);

        $gps = app(ShipmentGps::class);
        $measuredAt = $gps->measurement($validated);
        if ($measuredAt !== null && ! $gps->record($booking, $measuredAt, $lat, $lng)) {
            return response()->json(['success' => true, 'unchanged' => true]);
        }

        $telemetry = OpsFleetTelemetry::create([
            'manifest_id' => $leg->manifest_id,
            'device_id' => 'LIVE-OP-'.strtoupper(substr($leg->id, 0, 8)),
            'latitude' => $lat,
            'longitude' => $lng,
            'speed_knots' => $speed,
            'heading_degrees' => $heading,
            'measured_at_ms' => $measuredAt,
            'recorded_at' => $now,
        ]);

        $corridor = ($leg->from_hub_id ?? 'PIN').' -> '.($leg->to_hub_id ?? 'PIN');
        $carrierName = $leg->manifest?->vessel_or_vehicle_name ?? 'Field Unit GPS';
        $isLocal = $leg->isLocalDeliveryStep();
        $mode = strtoupper((string) ($leg->transport_mode ?: OpsShipmentLeg::MODE_SEA));

        $existing = $this->telemetryCache->getForBooking($booking->id) ?? [];
        $endpoints = DispatchLegTelemetryJob::resolveLegEndpoints($leg);
        $fraction = (float) ($existing['fraction'] ?? 0);
        $geometry = $existing['geometry'] ?? null;
        if ($endpoints !== null) {
            [$sLat, $sLng, $eLat, $eLng] = $endpoints;
            $totalKm = BaseMapBuilder::haversineKm($sLat, $sLng, $eLat, $eLng);
            if ($totalKm > 0.05) {
                $remainingKm = BaseMapBuilder::haversineKm($lat, $lng, $eLat, $eLng);
                $fraction = max(0.0, min(1.0, round(1.0 - ($remainingKm / $totalKm), 4)));
            }
            $geometry ??= app(RouteGeometryService::class)->resolveSegment($mode, $sLat, $sLng, $eLat, $eLng)['coordinates'];
        }
        $totalSteps = max(1, (int) ($existing['total_steps'] ?? 1));
        $step = (int) round($fraction * $totalSteps);
        $startedAtIso = $existing['started_at'] ?? ($leg->telemetry_started_at?->toIso8601String() ?? $now->toIso8601String());
        $durationMs = (int) ($existing['duration_ms'] ?? $leg->telemetry_duration_ms ?? 0);

        $this->telemetryCache->recordLegStep($leg, [
            'cargo_booking_id' => $booking->id,
            'position_source' => 'device_gps',
            'tracking_number' => $booking->tracking_number,
            'leg_id' => $leg->id,
            'sequence_order' => $leg->sequence_order,
            'leg_type' => $leg->leg_type,
            'transport_mode' => $leg->transport_mode,
            'carrier_name' => $carrierName,
            'corridor' => $corridor,
            'latitude' => $lat,
            'longitude' => $lng,
            'masked_latitude' => $isLocal ? $leg->fromHub?->latitude : $lat,
            'masked_longitude' => $isLocal ? $leg->fromHub?->longitude : $lng,
            'is_local_delivery' => $isLocal,
            'speed_knots' => $speed,
            'heading_degrees' => $heading,
            'geometry' => $geometry,
            'started_at' => $startedAtIso,
            'duration_ms' => $durationMs,
            'fraction' => $fraction,
            'step' => $step,
            'total_steps' => $totalSteps,
            'status' => OpsShipmentLeg::STATUS_IN_TRANSIT,
            'recorded_at' => $now->toIso8601String(),
        ]);

        try {
            broadcast(new FleetLocationUpdated($telemetry, [
                'cargo_booking_id' => $booking->id,
                'position_source' => 'device_gps',
                'tracking_number' => $booking->tracking_number,
                'cargo_status' => $booking->cargo_status,
                'leg_id' => $leg->id,
                'leg_type' => $leg->leg_type,
                'transport_mode' => $leg->transport_mode,
                'carrier_name' => $carrierName,
                'corridor' => $corridor,
                'status' => OpsShipmentLeg::STATUS_IN_TRANSIT,
                'geometry' => $geometry,
                'started_at' => $startedAtIso,
                'duration_ms' => $durationMs,
                'fraction' => $fraction,
                'step' => $step,
                'total_steps' => $totalSteps,
            ]));
        } catch (Throwable) {
        }

        return response()->json([
            'success' => true,
            'telemetry_id' => $telemetry->id,
            'fraction' => $fraction,
            'step' => $step,
            'total_steps' => $totalSteps,
            'recorded_at' => $now->toIso8601String(),
        ]);
    }
}
