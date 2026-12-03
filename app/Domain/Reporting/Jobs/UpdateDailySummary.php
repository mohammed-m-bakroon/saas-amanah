<?php

namespace App\Domain\Reporting\Jobs;

use App\Domain\Reporting\Actions\RefreshDailySummary;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;

/**
 * FR-22: a gift was recorded; recompute its day for the dashboard. Dispatched by RecordDonation
 * with the charity bound (QueueTenancy binds it again here).
 */
class UpdateDailySummary implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public string $date) {}

    public function handle(RefreshDailySummary $refresh): void
    {
        $refresh->handle(Carbon::parse($this->date, 'UTC'));
    }
}
