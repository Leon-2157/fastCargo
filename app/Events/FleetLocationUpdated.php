<?php

namespace App\Events;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsFleetTelemetry;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\Port;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class FleetLocationUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public OpsFleetTelemetry $telemetry,
        public array $metadata = []
    ) {}

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel('cargo-fleet.admin')];
        $bookingId = $this->metadata['cargo_booking_id'] ?? null;
        $booking = $bookingId ? OpsCargoBooking::find($bookingId, ['id', 'origin_hub_id', 'destination_hub_id']) : null;
        $legId = $this->metadata['leg_id'] ?? null;
        $leg = $legId ? OpsShipmentLeg::find($legId, ['from_hub_id', 'to_hub_id']) : null;
        $manifest = $this->telemetry->manifest_id
            ? $this->telemetry->manifest()->first(['origin_port_id', 'destination_port_id'])
            : null;

        if ($booking) {
            $channels[] = new PrivateChannel('cargo-fleet.booking.'.$booking->id);
        }
        $hubIds = array_values(array_unique(array_filter([
            $booking?->origin_hub_id,
            $booking?->destination_hub_id,
            $leg?->from_hub_id,
            $leg?->to_hub_id,
            $manifest?->origin_port_id,
            $manifest?->destination_port_id,
        ])));
        $countries = Port::whereKey($hubIds)->distinct()->pluck('country_code')->filter();
        foreach ($countries as $country) {
            $channels[] = new PrivateChannel('cargo-fleet.country.'.strtoupper($country));
        }

        return $channels;
    }

    /**
     * The event's broadcast name.
     */
    public function broadcastAs(): string
    {
        return 'fleet.location.updated';
    }

    /**
     * Get the data to broadcast.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->telemetry->id,
            'manifest_id' => $this->telemetry->manifest_id,
            'cargo_booking_id' => $this->metadata['cargo_booking_id'] ?? null,
            'tracking_number' => $this->metadata['tracking_number'] ?? null,
            'cargo_status' => $this->metadata['cargo_status'] ?? null,
            'leg_id' => $this->metadata['leg_id'] ?? null,
            'leg_type' => $this->metadata['leg_type'] ?? null,
            'transport_mode' => $this->metadata['transport_mode'] ?? null,
            'position_source' => $this->metadata['position_source'] ?? null,
            'device_id' => $this->telemetry->device_id,
            'latitude' => $this->telemetry->latitude !== null ? (float) $this->telemetry->latitude : null,
            'longitude' => $this->telemetry->longitude !== null ? (float) $this->telemetry->longitude : null,
            'speed_knots' => (float) $this->telemetry->speed_knots,
            'heading_degrees' => (float) $this->telemetry->heading_degrees,
            'recorded_at' => $this->telemetry->recorded_at?->toIso8601String() ?? now()->toIso8601String(),
            'carrier_name' => $this->metadata['carrier_name'] ?? 'MV FastCargo Horizon',
            'corridor' => $this->metadata['corridor'] ?? 'SGSIN -> IDTPP (Singapore Strait)',
            'status' => $this->metadata['status'] ?? 'IN_TRANSIT',
            'geometry' => $this->metadata['geometry'] ?? null,
            'started_at' => $this->metadata['started_at'] ?? null,
            'duration_ms' => $this->metadata['duration_ms'] ?? null,
            'fraction' => $this->metadata['fraction'] ?? null,
            'step' => $this->metadata['step'] ?? null,
            'total_steps' => $this->metadata['total_steps'] ?? null,
            'legs' => $this->metadata['legs'] ?? null,
        ];
    }
}
