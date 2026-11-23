<?php

namespace App\Console\Commands;

use App\Modules\Shared\Models\OpsFleetTelemetry;
use Illuminate\Console\Command;

class PruneFleetTelemetryCommand extends Command
{
    protected $signature = 'telemetry:prune';

    protected $description = 'Remove fleet telemetry older than 30 days';

    public function handle(): int
    {
        $cutoff = now()->subDays(30);
        $total = 0;
        do {
            $deleted = OpsFleetTelemetry::where('recorded_at', '<', $cutoff)->orderBy('recorded_at')->limit(1000)->delete();
            $total += $deleted;
        } while ($deleted === 1000);

        $this->info("Deleted {$total} expired telemetry records.");

        return self::SUCCESS;
    }
}
