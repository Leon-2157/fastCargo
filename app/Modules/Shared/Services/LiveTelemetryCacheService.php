<?php

namespace App\Modules\Shared\Services;

use App\Modules\Customer\Services\CustomerDashboardActivity;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use Illuminate\Support\Facades\Cache;

class LiveTelemetryCacheService
{
    private const CACHE_TTL_SECONDS = 300;

    /**
     * Persist the active leg's transient GPS telemetry frame for polling fallback and map hydration.
     *
     * @param  array<string, mixed>  $snapshot
     */
    public function recordLegStep(OpsShipmentLeg $leg, array $snapshot): void
    {
        if (! $leg->cargo_booking_id) {
            return;
        }

        Cache::put(
            $this->bookingCacheKey($leg->cargo_booking_id),
            $snapshot,
            now()->addSeconds(self::CACHE_TTL_SECONDS)
        );
    }

    /**
     * Fetch the latest cached telemetry snapshot for a single booking.
     *
     * @return array<string, mixed>|null
     */
    public function getForBooking(string $bookingId, bool $maskLocalCoords = false): ?array
    {
        $payload = Cache::get($this->bookingCacheKey($bookingId));
        if (! is_array($payload)) {
            return null;
        }

        if (($payload['position_source'] ?? null) === 'simulation'
            && ($payload['status'] ?? null) === OpsShipmentLeg::STATUS_ARRIVED_HUB) {
            $payload['status'] = OpsShipmentLeg::query()
                ->where('cargo_booking_id', $bookingId)
                ->whereKey($payload['leg_id'] ?? null)
                ->value('status');
        }

        if ($maskLocalCoords && ! empty($payload['is_local_delivery'])) {
            $payload['latitude'] = $payload['masked_latitude'] ?? null;
            $payload['longitude'] = $payload['masked_longitude'] ?? null;
            unset($payload['geometry']);
        }

        unset($payload['masked_latitude'], $payload['masked_longitude']);

        return $payload;
    }

    /**
     * @param  list<string>  $bookingIds
     * @return array<string, array<string, mixed>>
     */
    public function getManyForBookings(array $bookingIds, bool $maskLocalCoords = false): array
    {
        $results = [];
        foreach ($bookingIds as $bookingId) {
            $item = $this->getForBooking($bookingId, $maskLocalCoords);
            if ($item !== null) {
                $results[$bookingId] = $item;
            }
        }

        return $results;
    }

    public function forgetBooking(string $bookingId): void
    {
        Cache::forget($this->bookingCacheKey($bookingId));
    }

    private function bookingCacheKey(string $bookingId): string
    {
        return "live_telemetry:booking:{$bookingId}";
    }

    /**
     * Build a unified live telemetry JSON payload for customer, public (masked), and operator maps.
     *
     * @return array<string, mixed>
     */
    public function buildBookingSnapshot(OpsCargoBooking $booking, bool $maskLocalCoords = false, bool $staff = false): array
    {
        $booking->loadMissing(['shipmentLegs', 'originHub', 'destinationHub', 'route.originPort', 'route.destinationPort']);
        $live = $this->getForBooking($booking->id, $maskLocalCoords);
        $inTransitLeg = $booking->shipmentLegs->firstWhere('status', OpsShipmentLeg::STATUS_IN_TRANSIT);
        $activity = app(CustomerDashboardActivity::class);
        $tzService = app(UserTimezoneService::class);
        $events = $maskLocalCoords ? [] : $booking->trackingEvents()
            ->when($staff, fn ($query) => $query->with(['actor:id,name', 'operator.user:id,name']))
            ->limit(15)
            ->get()
            ->map(function ($event) use ($staff, $activity, $tzService): array {
                $data = $event->timelineData($staff);

                return [
                    ...$data,
                    'event_name' => $activity->localizeNotificationText($data['event_name']),
                    'latitude' => $data['latitude'] !== null ? (float) $data['latitude'] : null,
                    'longitude' => $data['longitude'] !== null ? (float) $data['longitude'] : null,
                    'display_metadata' => $event->displayMetadata($staff),
                    'formatted_time' => $tzService->format($event->effectiveTimestamp(), format: 'd M, H:i T'),
                ];
            })
            ->all();

        return [
            'cargo_booking_id' => $booking->id,
            'tracking_number' => $booking->tracking_number,
            'cargo_status' => $booking->cargo_status,
            'active_leg_id' => $inTransitLeg?->id ?? ($live['leg_id'] ?? null),
            'active_mode' => $live['transport_mode'] ?? $inTransitLeg?->transport_mode,
            'live' => $live,
            'legs' => $booking->shipmentLegs->sortBy('sequence_order')->map(fn (OpsShipmentLeg $leg): array => [
                'id' => $leg->id,
                'sequence_order' => $leg->sequence_order,
                'leg_type' => $leg->leg_type,
                'transport_mode' => $leg->transport_mode,
                'status' => $leg->status,
                'telemetry_started_at' => $leg->telemetry_started_at?->toIso8601String(),
                'telemetry_duration_ms' => $leg->telemetry_duration_ms,
            ])->values()->all(),
            'events' => $events,
        ];
    }
}
