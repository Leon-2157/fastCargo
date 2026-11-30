<?php

namespace Tests\Unit;

use App\Modules\Shared\Services\TelemetryDurationCalculator;
use Tests\TestCase;

class TelemetryDurationCalculatorTest extends TestCase
{
    public function test_uses_segment_distance_and_mode_acceleration_at_millisecond_precision(): void
    {
        $calculator = app(TelemetryDurationCalculator::class);

        foreach ([
            ['TRUCK', 250.0, 42857],
            ['TRUCK', 1000.0, 171429],
            ['SEA', 250.0, 93750],
            ['SEA', 1000.0, 375000],
            ['AIR', 250.0, 7500],
            ['AIR', 1000.0, 30000],
            ['SEA', 45000.0, 16875000],
        ] as [$mode, $distance, $milliseconds]) {
            $this->assertSame($milliseconds, $calculator->calculate($mode, $distance));
        }
    }

    public function test_invalid_inputs_have_no_animation_duration(): void
    {
        $calculator = app(TelemetryDurationCalculator::class);

        foreach ([0, -25, NAN, INF] as $distance) {
            $this->assertNull($calculator->calculate('TRUCK', $distance));
        }
        $this->assertNull($calculator->calculate('unknown', 100));
        config(['telemetry.mode_speeds_kmh.TRUCK' => 0]);
        $this->assertNull($calculator->calculate('TRUCK', 100));
    }
}
