<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// FR-10: trials that ended and payments past the grace period → read-only; paid → active again.
Schedule::command('billing:check-access')->dailyAt('03:00')->withoutOverlapping()->onOneServer();
