<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('idempotency:prune')->daily();
Schedule::command('sanctum:prune-expired')->daily();
Schedule::command('sitemap:generate')->daily();
Schedule::command('payments:expire-pending')->everyTenMinutes();
Schedule::command('payments:reconcile')->everyTenMinutes()->withoutOverlapping();
Schedule::command('payments:reconcile --from="-72 hours"')->daily()->withoutOverlapping();
Schedule::command('queue:check-stuck')->everyFiveMinutes();
Schedule::command('analytics:prune')->daily();
Schedule::command('orders:expire-guests')->everyTenMinutes();
