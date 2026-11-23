<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('bookings:cancel-expired-unpaid')->everyFiveMinutes();
Schedule::command('fx:sync-rates')->daily();
Schedule::command('ops:check-sla-breaches')->everyThirtyMinutes();
Schedule::command('system:heartbeat')->everyMinute()->withoutOverlapping();
Schedule::command('telemetry:prune')->daily()->withoutOverlapping();
Schedule::command('ops:alert-failed-jobs')->everyFifteenMinutes()->withoutOverlapping();
Schedule::call(fn () => DB::table('user_active_sessions')
    ->where('last_active_at', '<', now()->subMinutes((int) config('session.lifetime')))->delete())
    ->name('prune-stale-active-sessions')->daily()->withoutOverlapping();
