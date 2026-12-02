<?php

namespace App\Modules\Shared\Services;

class TelemetrySimulation
{
    public static function allowsArrival(): bool
    {
        $connection = config('database.default');

        return config('telemetry.simulation_arrivals') === true
            && app()->environment('simulation', 'testing')
            && in_array(config("database.connections.{$connection}.database"), ['FastCargo_simulation', 'FastCargo_test'], true)
            && in_array(config('queue.default'), ['sync', 'database'], true);
    }
}
