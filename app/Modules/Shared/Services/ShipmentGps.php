<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\OpsCargoBooking;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShipmentGps
{
    public function measurement(array $input): ?int
    {
        if (! isset($input['measured_at_ms'])) {
            return null;
        }

        $measuredAt = (int) $input['measured_at_ms'];
        if ($measuredAt > now()->getTimestampMs()) {
            throw ValidationException::withMessages(['measured_at_ms' => __('validation.date')]);
        }

        return $measuredAt;
    }

    public function record(OpsCargoBooking $booking, int $measuredAt, float $latitude, float $longitude): bool
    {
        return OpsCargoBooking::query()->whereKey($booking->id)
            ->where(fn ($query) => $query->whereNull('last_gps_measured_at_ms')->orWhere('last_gps_measured_at_ms', '<', $measuredAt))
            ->update([
                'last_gps_measured_at_ms' => $measuredAt,
                'last_gps_latitude' => $latitude,
                'last_gps_longitude' => $longitude,
                'updated_at' => DB::raw('updated_at'),
            ]) === 1;
    }

    public function evidence(OpsCargoBooking $booking): ?array
    {
        if (! $booking->last_gps_measured_at_ms || $booking->last_gps_latitude === null || $booking->last_gps_longitude === null) {
            return null;
        }

        $measuredAt = CarbonImmutable::createFromTimestampMs($booking->last_gps_measured_at_ms, 'UTC');
        $age = max(0, intdiv(now()->getTimestampMs() - $measuredAt->getTimestampMs(), 1000));

        return [
            'latitude' => (float) $booking->last_gps_latitude,
            'longitude' => (float) $booking->last_gps_longitude,
            'measured_at' => $measuredAt->toISOString(),
            'age_seconds' => $age,
            'stale' => $age >= max(1, (int) config('telemetry.gps_stale_seconds')),
        ];
    }
}
