<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('coexistence:check-heartbeat')->daily();
Schedule::command('logs:prune-webhooks')->daily();
Schedule::command('pulse:check-alerts')->everyFiveMinutes();
Schedule::command('backup:database-s3')->dailyAt('02:00');
