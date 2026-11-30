<?php

namespace App\Modules\Customer\Services;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Services\CountryDirectoryService;

class ConsignmentPosition
{
    public function __construct(private CountryDirectoryService $directory) {}

    public function describe(OpsCargoBooking $booking, ?array $frame = null): array
    {
        $legs = $booking->shipmentLegs;
        $finished = $legs->whereIn('status', ['HANDED_OVER', 'COMPLETED', 'ARRIVED_HUB']);
        $moving = $legs->firstWhere('status', 'IN_TRANSIT');
        $arrived = $finished->last();
        $origin = $booking->originHub ?? $booking->route?->originPort;
        $destination = $booking->destinationHub ?? $booking->route?->destinationPort;
        $delivered = $booking->cargo_status === 'DELIVERED';
        $towards = $moving || in_array($booking->cargo_status, ['SAILING', 'IN_TRANSIT', 'OUT_FOR_DELIVERY'], true) && ! $arrived;
        $hub = $delivered ? $destination : ($towards ? ($moving?->toHub ?? $destination) : ($arrived?->toHub ?? $origin));
        $label = $this->directory->formatHubLabel($hub);
        $key = $delivered ? 'delivered_at' : ($towards ? 'towards' : 'at');
        $fraction = $moving && ($frame['leg_id'] ?? null) === $moving->id ? max(0, min(1, $frame['fraction'] ?? 0)) : 0;
        $count = $legs->count();

        $isSameHub = $booking->origin_hub_id !== null
            && $booking->destination_hub_id !== null
            && $booking->origin_hub_id === $booking->destination_hub_id;
        $firstLegMode = $legs->sortBy('sequence_order')->first()?->transport_mode;
        $mode = $moving?->transport_mode
            ?? $booking->route?->transport_mode
            ?? ($isSameHub ? 'TRUCK' : ($firstLegMode ?? ($booking->service_tier === 'EXPRESS' ? 'AIR' : 'TRUCK')));

        return [
            'realtime_location' => $label ? __('dashboard.'.$key, ['hub' => $label]) : __('dashboard.awaiting_location'),
            'transport_mode' => in_array($mode, ['AIR', 'SEA']) ? $mode : 'TRUCK',
            'progress_pct' => $delivered ? 100 : min(99, (int) round(100 * ($finished->count() + $fraction) / max(1, $count))),
            'leg_count' => $count,
            'completed_legs' => $finished->count(),
            'active_leg_id' => $moving?->id,
            'leg_positions' => $legs->values()->mapWithKeys(function ($leg, $index) {
                $hub = $this->directory->formatHubLabel($leg->toHub);

                return [$leg->id => ['index' => $index, 'towards' => $hub ? __('dashboard.towards', ['hub' => $hub]) : '',
                    'at' => $hub ? __('dashboard.at', ['hub' => $hub]) : '']];
            })->all(),
            'corridor' => implode(' → ', array_filter([$this->directory->formatHubLabel($origin), $this->directory->formatHubLabel($destination)])),
        ];
    }
}
