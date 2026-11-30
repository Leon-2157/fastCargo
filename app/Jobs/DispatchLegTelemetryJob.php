<?php

namespace App\Jobs;

use App\Events\FleetLocationUpdated;
use App\Modules\Operator\Services\LegExecutionService;
use App\Modules\Shared\Models\OpsFleetTelemetry;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use App\Modules\Shared\Services\TelemetrySimulation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Testing\Fakes\QueueFake;

class DispatchLegTelemetryJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(
        public string $legId,
        public int $step = 1,
        public ?int $totalSteps = null
    ) {
        $this->onQueue('telemetry');
    }

    public static function queueCompletion(OpsShipmentLeg $leg): void
    {
        if (! $leg->telemetry_started_at || $leg->telemetry_duration_ms <= 0
            || (config('queue.default') === 'sync' && ! (Queue::getFacadeRoot() instanceof QueueFake))) {
            return;
        }

        $finish = $leg->telemetry_started_at->getTimestampMs() + $leg->telemetry_duration_ms;
        $remaining = max(0, (int) ceil(($finish - now()->getTimestampMs()) / 1000));
        self::dispatch($leg->id, 1, 1)->delay(now()->addSeconds($remaining));
    }

    public function handle(): void
    {
        $leg = OpsShipmentLeg::with(['cargoBooking.escrowLedger', 'cargoBooking.shipmentLegs', 'fromHub', 'toHub', 'manifest'])
            ->find($this->legId);

        if (! $leg || $leg->status !== OpsShipmentLeg::STATUS_IN_TRANSIT) {
            return;
        }

        $booking = $leg->cargoBooking;
        if (! $booking || ! $booking->hasPickupOrLegacyProgress() || $booking->isExecutionHalted() || $booking->escrowLedger?->isFrozenOrRefunded() || $booking->shipmentLegs->contains('status', OpsShipmentLeg::STATUS_FAILED)) {
            return;
        }

        $durationMs = (int) $leg->telemetry_duration_ms;
        $startedAt = $leg->telemetry_started_at;

        if (! $startedAt || $durationMs <= 0) {
            return;
        }

        if (now()->getTimestampMs() < $startedAt->getTimestampMs() + $durationMs) {
            self::queueCompletion($leg);

            return;
        }

        $live = app(LiveTelemetryCacheService::class)->getForBooking($leg->cargo_booking_id);
        if (($live['leg_id'] ?? null) === $leg->id && ($live['position_source'] ?? null) === 'device_gps') {
            return;
        }

        $mode = (string) $leg->transport_mode;
        $endpoints = self::resolveLegEndpoints($leg);
        if ($endpoints === null) {
            return;
        }

        [$startLat, $startLng, $endLat, $endLng] = $endpoints;
        $segment = app(RouteGeometryService::class)->resolveSegment($mode, $startLat, $startLng, $endLat, $endLng);
        $geometry = $segment['coordinates'] ?? [[$startLng, $startLat], [$endLng, $endLat]];
        $endpoint = $geometry[count($geometry) - 1];
        $previousPoint = $geometry[max(0, count($geometry) - 2)];
        [$currLng, $currLat] = $endpoint;
        $heading = $this->computeBearing((float) $previousPoint[1], (float) $previousPoint[0], (float) $currLat, (float) $currLng);

        $speed = match ($mode) {
            OpsShipmentLeg::MODE_AIR => 420.0,
            OpsShipmentLeg::MODE_SEA => 18.5,
            default => 42.0,
        };

        $telemetry = new OpsFleetTelemetry([
            'manifest_id' => $leg->manifest_id,
            'device_id' => 'GPS-'.strtoupper(substr($leg->id, 0, 8)),
            'latitude' => $currLat,
            'longitude' => $currLng,
            'speed_knots' => $speed,
            'heading_degrees' => $heading,
            'recorded_at' => now(),
        ]);

        if ($leg->manifest_id && TelemetrySimulation::allowsArrival()) {
            $telemetry->save();
        }

        $legStatus = $leg->status;
        $carrierName = $leg->manifest?->vessel_or_vehicle_name ?? "FastCargo {$mode}";
        $corridor = ($leg->from_hub_id ?? 'PIN').' -> '.($leg->to_hub_id ?? 'PIN');
        $isLocal = $leg->isLocalDeliveryStep();
        $maskedLat = $leg->fromHub?->latitude ?? $leg->toHub?->latitude;
        $maskedLng = $leg->fromHub?->longitude ?? $leg->toHub?->longitude;
        $startedAtIso = $startedAt->toIso8601String();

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
            'latitude' => $currLat,
            'longitude' => $currLng,
            'masked_latitude' => $isLocal ? $maskedLat : $currLat,
            'masked_longitude' => $isLocal ? $maskedLng : $currLng,
            'is_local_delivery' => $isLocal,
            'speed_knots' => $speed,
            'heading_degrees' => $heading,
            'geometry' => $geometry,
            'started_at' => $startedAtIso,
            'duration_ms' => $durationMs,
            'fraction' => 1.0,
            'step' => 1,
            'total_steps' => 1,
            'status' => $legStatus,
            'recorded_at' => now()->toIso8601String(),
        ]);

        $legsSummary = $booking->shipmentLegs->sortBy('sequence_order')->map(fn (OpsShipmentLeg $item): array => [
            'id' => $item->id,
            'sequence_order' => $item->sequence_order,
            'status' => $item->id === $leg->id ? $legStatus : $item->status,
        ])->values()->all();

        try {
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
                'status' => $legStatus,
                'geometry' => $geometry,
                'started_at' => $startedAtIso,
                'duration_ms' => $durationMs,
                'fraction' => 1.0,
                'heading_degrees' => $heading,
                'speed_knots' => $speed,
                'step' => 1,
                'total_steps' => 1,
                'legs' => $legsSummary,
            ]));
        } catch (\Throwable $e) {
            Log::debug('Telemetry socket broadcast skipped', ['error' => $e->getMessage()]);
        }

        if (! $leg->manifest_id && TelemetrySimulation::allowsArrival()) {
            app(LegExecutionService::class)->completeLegAndAdvanceChain($leg);
        }
    }

    /** @return array{float, float, float, float}|null */
    public static function resolveLegEndpoints(OpsShipmentLeg $leg): ?array
    {
        $booking = $leg->cargoBooking;
        $from = $leg->fromHub;
        $to = $leg->toHub;
        $coordinates = match ($leg->leg_type) {
            OpsShipmentLeg::TYPE_FIRST_MILE => [
                $booking?->origin_lat, $booking?->origin_lng,
                ($to ?? $from)?->latitude, ($to ?? $from)?->longitude,
            ],
            OpsShipmentLeg::TYPE_LAST_MILE => [
                $from?->latitude, $from?->longitude,
                $booking?->destination_lat, $booking?->destination_lng,
            ],
            default => [$from?->latitude, $from?->longitude, $to?->latitude, $to?->longitude],
        };

        foreach ($coordinates as $index => $coordinate) {
            if (! is_numeric($coordinate) || ! is_finite((float) $coordinate)
                || abs((float) $coordinate) > ($index % 2 === 0 ? 90 : 180)) {
                return null;
            }
        }

        return array_map('floatval', $coordinates);
    }

    private function computeBearing(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLng = deg2rad($lng2 - $lng1);
        $y = sin($dLng) * cos(deg2rad($lat2));
        $x = cos(deg2rad($lat1)) * sin(deg2rad($lat2)) - sin(deg2rad($lat1)) * cos(deg2rad($lat2)) * cos($dLng);

        return round(fmod(rad2deg(atan2($y, $x)) + 360.0, 360.0), 2);
    }
}
