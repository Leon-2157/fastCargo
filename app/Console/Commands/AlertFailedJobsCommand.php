<?php

namespace App\Console\Commands;

use App\Modules\Shared\Models\User;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

class AlertFailedJobsCommand extends Command
{
    protected $signature = 'ops:alert-failed-jobs';

    protected $description = 'Notify administrators when failed jobs increase';

    public function handle(): int
    {
        $key = 'system_health:failed_jobs_count';
        $count = DB::table(config('queue.failed.table', 'failed_jobs'))->count();
        $previous = (int) Cache::get($key, 0);

        if ($count > $previous) {
            $message = __(':diff additional failed queue jobs. :total require review.', ['diff' => $count - $previous, 'total' => $count]);
            $url = route('admin.health.index');
            $notification = new ShipmentStatusNotification('', 'QUEUE_FAILURES', __('Queue Failures Increased'), $message, $url);
            User::where('user_type', 'ADMIN_USER')->where('status', 'ACTIVE')->chunkById(100, function ($admins) use ($notification): void {
                foreach ($admins as $admin) {
                    try {
                        Notification::sendNow($admin, clone $notification);
                    } catch (Throwable $error) {
                        report($error);
                    }
                }
            });
        }
        Cache::forever($key, $count);

        return self::SUCCESS;
    }
}
