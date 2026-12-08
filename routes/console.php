<?php

use App\Domain\Donors\Jobs\ExportDonations;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// FR-21: donation exports carry donors' names and emails; their links expire, so the files go too.
Artisan::command('exports:prune', function () {
    $disk = Storage::disk(ExportDonations::DISK);
    $cutoff = now()->subDays(ExportDonations::EXPORT_DAYS)->getTimestamp();
    $old = array_filter($disk->allFiles('exports'), fn (string $file): bool => $disk->lastModified($file) < $cutoff);

    $disk->delete(array_values($old));
    $this->info(count($old).' old export file(s) removed.');
})->purpose('Delete donation exports whose download links have expired');

// FR-10: trials that ended and payments past the grace period → read-only; paid → active again.
Schedule::command('billing:check-access')->dailyAt('03:00')->withoutOverlapping()->onOneServer();
Schedule::command('exports:prune')->dailyAt('03:30')->onOneServer();

// NFR-06: daily database backup, 7 days kept.
Schedule::command('backup:database')->dailyAt('01:30')->withoutOverlapping()->onOneServer();

// Week 8: rebuild the demo charity (only if it exists) so its numbers stay dated from today.
Schedule::command('demo:seed --refresh')->dailyAt('04:00')->withoutOverlapping()->onOneServer();

// NFR-09: Horizon's throughput/wait-time graphs.
Schedule::command('horizon:snapshot')->everyFiveMinutes()->onOneServer();

// FR-22: jobs keep the dashboard summaries current; this recomputes the last two days in case one was lost.
Schedule::command('reporting:refresh-summaries --days=2')->dailyAt('02:30')->withoutOverlapping()->onOneServer();
