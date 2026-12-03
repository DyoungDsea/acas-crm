<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Raises the invoices of service contracts marked "auto bill" (ACAS Pharmaceutical).
// The server must run `php artisan schedule:run` every minute (cron) for this to fire.
Schedule::command('contracts:bill')->dailyAt('06:00');
Schedule::command('reminders:digest')->dailyAt('07:30');
