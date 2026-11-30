<?php

namespace App\Modules\Shared\Services;

class TelemetryDurationCalculator
{
    public function calculate(string $mode, float $distanceKm): ?int
    {
        $mode = strtoupper(trim($mode));
        $speed = (float) config("telemetry.mode_speeds_kmh.{$mode}");
        $factor = (float) config("telemetry.mode_acceleration.{$mode}");

        if (! is_finite($distanceKm) || ! is_finite($speed) || ! is_finite($factor)
            || $distanceKm <= 0 || $speed <= 0 || $factor <= 0) {
            return null;
        }

        $milliseconds = $distanceKm / $speed * 3600 / $factor * 1000;

        return is_finite($milliseconds) && $milliseconds >= 0.5 && $milliseconds < PHP_INT_MAX
            ? (int) round($milliseconds)
            : null;
    }
}
