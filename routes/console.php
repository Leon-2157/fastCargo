<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('bookings:cancel-expired-unpaid')->everyFiveMinutes();
Schedule::command('fx:sync-rates')->daily();
Schedule::command('ops:check-sla-breaches')->everyThirtyMinutes();
Schedule::command('system:heartbeat')->everyMinute()->withoutOverlapping();
Schedule::command('telemetry:prune')->daily()->withoutOverlapping();
Schedule::command('ops:alert-failed-jobs')->everyFifteenMinutes()->withoutOverlapping();
