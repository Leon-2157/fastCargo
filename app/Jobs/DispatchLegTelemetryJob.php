<?php

namespace App\Jobs;

use App\Events\FleetLocationUpdated;
use App\Modules\Operator\Services\LegExecutionService;
use App\Modules\Shared\Models\OpsFleetTelemetry;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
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
        if ($this->totalSteps === null) {
            $leg = OpsShipmentLeg::find($this->legId);
            $this->totalSteps = ($leg && $leg->isLocalDeliveryStep()) ? 5 : 10;
        }
    }

    public function handle(): void
    {
        $leg = OpsShipmentLeg::with(['cargoBooking.escrowLedger', 'cargoBooking.shipmentLegs', 'fromHub', 'toHub', 'manifest'])
            ->find($this->legId);

        if (! $leg || ! in_array($leg->status, [OpsShipmentLeg::STATUS_IN_TRANSIT, OpsShipmentLeg::STATUS_ASSIGNED], true)) {
            return;
        }

        $booking = $leg->cargoBooking;
        if (! $booking || $booking->isExecutionHalted()) {
            return;
        }

        if ($booking->escrowLedger && $booking->escrowLedger->isFrozenOrRefunded()) {
            return;
        }

        if ($booking->shipmentLegs->contains('status', OpsShipmentLeg::STATUS_FAILED)) {
            return;
        }

        $totalSteps = max(1, (int) ($this->totalSteps ?? ($leg->isLocalDeliveryStep() ? 5 : 10)));
        [$startLat, $startLng, $endLat, $endLng] = $this->resolveEndpoints($leg);

        $fraction = min(1.0, max(0.1, $this->step / $totalSteps));
        $currLat = round($startLat + (($endLat - $startLat) * $fraction), 7);
        $currLng = round($startLng + (($endLng - $startLng) * $fraction), 7);
        $heading = $this->computeBearing($startLat, $startLng, $endLat, $endLng);
        $speed = match ($leg->transport_mode) {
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

        if ($leg->manifest_id) {
            $telemetry->save();
        }

        $legStatus = $this->step >= $totalSteps ? OpsShipmentLeg::STATUS_ARRIVED_HUB : OpsShipmentLeg::STATUS_IN_TRANSIT;
        $carrierName = $leg->manifest?->vessel_or_vehicle_name ?? "FastCargo {$leg->transport_mode}";
        $corridor = ($leg->from_hub_id ?? 'PIN').' -> '.($leg->to_hub_id ?? 'PIN');
        $isLocal = $leg->isLocalDeliveryStep();
        $maskedLat = (float) ($leg->fromHub?->latitude ?? $leg->toHub?->latitude ?? $currLat);
        $maskedLng = (float) ($leg->fromHub?->longitude ?? $leg->toHub?->longitude ?? $currLng);

        app(LiveTelemetryCacheService::class)->recordLegStep($leg, [
            'cargo_booking_id' => $leg->cargo_booking_id,
            'tracking_number' => $leg->cargoBooking?->tracking_number,
            'leg_id' => $leg->id,
            'sequence_order' => $leg->sequence_order,
            'leg_type' => $leg->leg_type,
            'transport_mode' => $leg->transport_mode,
            'carrier_name' => $carrierName,
            'corridor' => $corridor,
            'latitude' => $currLat,
            'longitude' => $currLng,
            'masked_latitude' => $isLocal ? $maskedLat : $currLat,
            'masked_longitude' => $isLocal ? $maskedLng : $currLng,
            'is_local_delivery' => $isLocal,
            'speed_knots' => $speed,
            'heading_degrees' => $heading,
            'step' => $this->step,
            'total_steps' => $totalSteps,
            'status' => $legStatus,
            'recorded_at' => now()->toIso8601String(),
        ]);

        try {
            broadcast(new FleetLocationUpdated($telemetry, [
                'cargo_booking_id' => $leg->cargo_booking_id,
                'leg_id' => $leg->id,
                'leg_type' => $leg->leg_type,
                'transport_mode' => $leg->transport_mode,
                'carrier_name' => $carrierName,
                'corridor' => $corridor,
                'status' => $legStatus,
                'step' => $this->step,
                'total_steps' => $totalSteps,
            ]));
        } catch (\Throwable $e) {
            Log::debug('Telemetry socket broadcast skipped', ['error' => $e->getMessage()]);
        }

        if ($this->step < $totalSteps) {
            if (config('queue.default') !== 'sync' || (Queue::getFacadeRoot() instanceof QueueFake)) {
                self::dispatch($leg->id, $this->step + 1, $totalSteps)
                    ->delay(now()->addSecond());
            }

            return;
        }

        app(LegExecutionService::class)->completeLegAndAdvanceChain($leg);
    }

    /**
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    private function resolveEndpoints(OpsShipmentLeg $leg): array
    {
        $booking = $leg->cargoBooking;
        $fromHub = $leg->fromHub;
        $toHub = $leg->toHub;

        if ($leg->leg_type === OpsShipmentLeg::TYPE_FIRST_MILE && $booking?->origin_lat && $booking?->origin_lng && $fromHub) {
            return [(float) $booking->origin_lat, (float) $booking->origin_lng, (float) $fromHub->latitude, (float) $fromHub->longitude];
        }

        if ($leg->leg_type === OpsShipmentLeg::TYPE_LAST_MILE && $booking?->destination_lat && $booking?->destination_lng && $fromHub) {
            return [(float) $fromHub->latitude, (float) $fromHub->longitude, (float) $booking->destination_lat, (float) $booking->destination_lng];
        }

        $startLat = (float) ($fromHub?->latitude ?? $booking?->origin_lat ?? -6.1050);
        $startLng = (float) ($fromHub?->longitude ?? $booking?->origin_lng ?? 106.8847);
        $endLat = (float) ($toHub?->latitude ?? $booking?->destination_lat ?? $startLat);
        $endLng = (float) ($toHub?->longitude ?? $booking?->destination_lng ?? $startLng);

        return [$startLat, $startLng, $endLat, $endLng];
    }

    private function computeBearing(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLng = deg2rad($lng2 - $lng1);
        $y = sin($dLng) * cos(deg2rad($lat2));
        $x = cos(deg2rad($lat1)) * sin(deg2rad($lat2)) - sin(deg2rad($lat1)) * cos(deg2rad($lat2)) * cos($dLng);

        return round(fmod(rad2deg(atan2($y, $x)) + 360.0, 360.0), 2);
    }
}
