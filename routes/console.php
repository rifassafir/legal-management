<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Flag files that have overstayed their stage's SLA and notify the
// escalation contact + file team (first detection only). Needs the
// scheduler running: `* * * * * php artisan schedule:run` in cron.
Illuminate\Support\Facades\Schedule::call(fn () => app(\App\Services\WorkflowEngine::class)->checkSlaBreaches())
    ->name('check-sla-breaches')
    ->hourly()
    ->withoutOverlapping();
