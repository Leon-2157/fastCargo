<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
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
