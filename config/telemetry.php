<?php

return [
    'gps_stale_seconds' => (int) env('TELEMETRY_GPS_STALE_SECONDS', 120),
    'simulation_arrivals' => env('TELEMETRY_SIMULATION_ARRIVALS', false),
    'mode_speeds_kmh' => [
        'AIR' => 800.0,
        'TRUCK' => 60.0,
        'SEA' => 32.0,
    ],
    'mode_acceleration' => [
        'TRUCK' => 350.0,
        'SEA' => 300.0,
        'AIR' => 150.0,
    ],
];
