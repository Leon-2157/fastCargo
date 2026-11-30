<?php

namespace App\Modules\Operator\Services\Legs;

use App\Events\FleetLocationUpdated;
use App\Jobs\DispatchLegTelemetryJob;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsFleetTelemetry;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Services\EscrowSettlementService;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\Services\Maps\BaseMapBuilder;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use App\Modules\Shared\Services\TelemetryDurationCalculator;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class LegTransitionCoordinator
{
    public function __construct(private readonly EscrowSettlementService $escrowService) {}

    public function startLegInternal(
        OpsShipmentLeg $leg,
        OpsCargoBooking $booking,
        ?OpsOperatorProfile $actor,
        string $verb
    ): OpsShipmentLeg {
        if (! $booking->hasPickupOrLegacyProgress()) {
            throw ValidationException::withMessages(['pickup' => __('pickup.handover_required')]);
        }

        $now = now();
        $mode = strtoupper((string) ($leg->transport_mode ?: OpsShipmentLeg::MODE_SEA));
        if (! $leg->relationLoaded('cargoBooking') && $leg->cargo_booking_id === $booking->id) {
            $leg->setRelation('cargoBooking', $booking);
        }
        $durationMs = $this->resolveDuration($leg, (string) $leg->transport_mode);
        $slaHours = match ($mode) {
            OpsShipmentLeg::MODE_AIR => 24,
            OpsShipmentLeg::MODE_TRUCK => 48,
            default => 96,
        };

        $leg->update([
            'status' => OpsShipmentLeg::STATUS_IN_TRANSIT,
            'departed_at' => $leg->departed_at ?? $now,
            'telemetry_started_at' => $durationMs !== null ? $now : null,
            'telemetry_duration_ms' => $durationMs,
            'sla_due_at' => $leg->sla_due_at ?? $now->copy()->addHours($slaHours),
            'assigned_operator_id' => $leg->assigned_operator_id ?: $actor?->id,
            'customs_cleared_at' => $leg->customs_type === 'EXPORT' ? ($leg->customs_cleared_at ?? $now) : $leg->customs_cleared_at,
        ]);

        $nextBookingStatus = $this->resolveBookingStatusForLeg($leg, $booking);
        $booking->update(['cargo_status' => $nextBookingStatus]);

        $isFirstMile = $leg->leg_type === OpsShipmentLeg::TYPE_FIRST_MILE;
        $hub = $isFirstMile ? null : $leg->fromHub;
        $departLabel = $isFirstMile ? 'Origin Pickup' : ($hub?->name ?? $leg->from_hub_id);
        $system = $verb === 'auto-dispatched' || $actor === null;
        $location = $system ? [] : OpsTrackingEvent::hubLocation($hub);
        if ($isFirstMile && $booking->origin_lat !== null && $booking->origin_lng !== null) {
            $location = [
                'location_source' => 'declared_origin',
                'location_name' => __('tracking.planned_origin'),
                'latitude' => $booking->origin_lat,
                'longitude' => $booking->origin_lng,
            ];
        }

        $booking->trackingEvents()->create([
            'event_type' => 'leg_dispatched',
            'event_name' => "Leg #{$leg->sequence_order} ({$leg->leg_type} / {$leg->transport_mode}) {$verb} from {$departLabel}",
            'current_status' => $nextBookingStatus,
            'source' => $system ? 'system' : 'operator',
            'actor_role' => $system ? 'system' : 'operator',
            'actor_user_id' => $system ? null : $actor->user_id,
            'operator_id' => $system ? null : $actor->id,
            'event_timestamp' => $now,
            ...$location,
        ]);

        $this->escrowService->syncFromLegProgress($booking, $leg->fresh());

        return $leg;
    }

    public function markLegCompleted(OpsShipmentLeg $leg, CarbonInterface $now, ?string $fallbackOperatorId = null): void
    {
        $leg->update([
            'status' => OpsShipmentLeg::STATUS_COMPLETED,
            'arrived_at' => $leg->arrived_at ?? $now,
            'arrived_at_hub_at' => $leg->arrived_at_hub_at ?? $leg->arrived_at ?? $now,
            'handed_over_at' => $now,
            'assigned_operator_id' => $fallbackOperatorId !== null
                ? ($leg->assigned_operator_id ?: $fallbackOperatorId)
                : $leg->assigned_operator_id,
            'customs_cleared_at' => $leg->leg_type === OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL
                ? ($leg->customs_cleared_at ?? $now)
                : $leg->customs_cleared_at,
        ]);
    }

    public function resolveBookingStatusForLeg(OpsShipmentLeg $leg, ?OpsCargoBooking $booking = null): string
    {
        return match ($leg->leg_type) {
            OpsShipmentLeg::TYPE_FIRST_MILE => ($booking ?? $leg->cargoBooking)?->actual_pickup_at
                ? OpsCargoBooking::STATUS_PICKED_UP : OpsCargoBooking::STATUS_BOOKED,
            OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL => OpsCargoBooking::STATUS_SAILING,
            OpsShipmentLeg::TYPE_LAST_MILE => 'OUT_FOR_DELIVERY',
            default => OpsCargoBooking::STATUS_IN_TRANSIT,
        };
    }

    public function broadcastInitialTelemetry(OpsShipmentLeg $leg, OpsCargoBooking $booking): void
    {
        $endpoints = DispatchLegTelemetryJob::resolveLegEndpoints($leg);
        $durationMs = (int) $leg->telemetry_duration_ms;
        if (! $leg->telemetry_started_at || $durationMs <= 0 || $endpoints === null) {
            return;
        }

        $mode = (string) $leg->transport_mode;
        [$sLat, $sLng, $eLat, $eLng] = $endpoints;
        $segment = app(RouteGeometryService::class)->resolveSegment($mode, $sLat, $sLng, $eLat, $eLng);
        $geometry = $segment['coordinates'] ?? [[$sLng, $sLat], [$eLng, $eLat]];
        $speed = match ($mode) {
            OpsShipmentLeg::MODE_AIR => 420.0,
            OpsShipmentLeg::MODE_SEA => 18.5,
            default => 42.0,
        };
        $startedAtIso = $leg->telemetry_started_at->toIso8601String();
        $carrierName = $leg->manifest?->vessel_or_vehicle_name ?? "FastCargo {$mode}";
        $corridor = ($leg->from_hub_id ?? 'PIN').' -> '.($leg->to_hub_id ?? 'PIN');
        $isLocal = $leg->isLocalDeliveryStep();
        $maskedLat = $leg->fromHub?->latitude ?? $leg->toHub?->latitude;
        $maskedLng = $leg->fromHub?->longitude ?? $leg->toHub?->longitude;

        app(LiveTelemetryCacheService::class)->recordLegStep($leg, [
            'cargo_booking_id' => $leg->cargo_booking_id,
            'tracking_number' => $booking->tracking_number,
            'position_source' => 'simulation',
            'leg_id' => $leg->id,
            'sequence_order' => $leg->sequence_order,
            'leg_type' => $leg->leg_type,
            'transport_mode' => $mode,
            'carrier_name' => $carrierName,
            'corridor' => $corridor,
            'latitude' => $sLat,
            'longitude' => $sLng,
            'masked_latitude' => $isLocal ? $maskedLat : $sLat,
            'masked_longitude' => $isLocal ? $maskedLng : $sLng,
            'is_local_delivery' => $isLocal,
            'speed_knots' => $speed,
            'heading_degrees' => 0.0,
            'geometry' => $geometry,
            'started_at' => $startedAtIso,
            'duration_ms' => $durationMs,
            'fraction' => 0.0,
            'step' => 0,
            'total_steps' => 1,
            'status' => OpsShipmentLeg::STATUS_IN_TRANSIT,
            'recorded_at' => now()->toIso8601String(),
        ]);

        try {
            $telemetry = new OpsFleetTelemetry([
                'manifest_id' => $leg->manifest_id,
                'device_id' => 'GPS-'.strtoupper(substr($leg->id, 0, 8)),
                'latitude' => $sLat,
                'longitude' => $sLng,
                'speed_knots' => $speed,
                'heading_degrees' => 0.0,
                'recorded_at' => now(),
            ]);
            $booking->loadMissing('shipmentLegs');
            $legsSummary = $booking->shipmentLegs->sortBy('sequence_order')->map(fn (OpsShipmentLeg $item): array => [
                'id' => $item->id,
                'sequence_order' => $item->sequence_order,
                'status' => $item->status,
            ])->values()->all();

            broadcast(new FleetLocationUpdated($telemetry, [
                'cargo_booking_id' => $leg->cargo_booking_id,
                'tracking_number' => $booking->tracking_number,
                'position_source' => 'simulation',
                'cargo_status' => $booking->cargo_status,
                'leg_id' => $leg->id,
                'leg_type' => $leg->leg_type,
                'transport_mode' => $mode,
                'carrier_name' => $carrierName,
                'corridor' => $corridor,
                'status' => OpsShipmentLeg::STATUS_IN_TRANSIT,
                'geometry' => $geometry,
                'started_at' => $startedAtIso,
                'duration_ms' => $durationMs,
                'fraction' => 0.0,
                'heading_degrees' => 0.0,
                'speed_knots' => $speed,
                'step' => 0,
                'total_steps' => 1,
                'legs' => $legsSummary,
            ]));
        } catch (\Throwable $e) {
            Log::debug('Initial telemetry socket broadcast skipped', ['error' => $e->getMessage()]);
        }
    }

    /**
     * @return array{lat: float, lng: float}
     */
    public function resolveDestinationCoordinates(OpsShipmentLeg $leg, OpsCargoBooking $booking): array
    {
        $isLastMileWithPin = $leg->leg_type === OpsShipmentLeg::TYPE_LAST_MILE && $booking->destination_lat && $booking->destination_lng;

        return [
            'lat' => $isLastMileWithPin
                ? (float) $booking->destination_lat
                : (float) ($leg->toHub?->latitude ?? $booking->destination_lat ?? -6.1050),
            'lng' => $isLastMileWithPin
                ? (float) $booking->destination_lng
                : (float) ($leg->toHub?->longitude ?? $booking->destination_lng ?? 106.8847),
        ];
    }

    private function resolveDuration(OpsShipmentLeg $leg, string $mode): ?int
    {
        $leg->loadMissing(['cargoBooking', 'fromHub', 'toHub']);
        $endpoints = DispatchLegTelemetryJob::resolveLegEndpoints($leg);
        if ($endpoints === null) {
            return null;
        }

        $distanceKm = (float) $leg->distance_km;
        if ($distanceKm === 0.0) {
            [$sLat, $sLng, $eLat, $eLng] = $endpoints;
            $segment = app(RouteGeometryService::class)->resolveSegment($mode, $sLat, $sLng, $eLat, $eLng);
            $distanceKm = (float) ($segment['distance_km'] ?? BaseMapBuilder::haversineKm($sLat, $sLng, $eLat, $eLng));
        }

        return app(TelemetryDurationCalculator::class)->calculate($mode, $distanceKm);
    }
}
