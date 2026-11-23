<?php

namespace App\Console\Commands;

use App\Jobs\RecordQueueHeartbeat;
use App\Modules\Shared\Services\SystemHealthService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SystemHeartbeatCommand extends Command
{
    protected $signature = 'system:heartbeat';

    protected $description = 'Record scheduler and queue worker heartbeat';

    public function handle(): int
    {
        Cache::put(SystemHealthService::SCHEDULER_KEY, now()->timestamp, 600);
        RecordQueueHeartbeat::dispatch();

        return self::SUCCESS;
    }
}
