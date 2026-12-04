<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Read-only. Detection latency is this interval plus the short commit-to-anchor flush.
// The command prints categories and sequences, not event context or keys.
Schedule::command('mediguide:audit-verify')
    ->hourly()
    ->withoutOverlapping();
