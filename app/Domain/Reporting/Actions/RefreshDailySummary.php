<?php

namespace App\Domain\Reporting\Actions;

use App\Domain\Donations\Models\Donation;
use App\Domain\Reporting\Models\DailySummary;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * FR-22: recompute one day of the bound charity from its donations. Replacing the day's rows (not
 * adding to them) makes it safe to run any number of times, in any order, so the summary always
 * equals the donations.
 */
final class RefreshDailySummary
{
    public function handle(Carbon $day): void
    {
        $start = $day->copy()->utc()->startOfDay();
        $end = $start->copy()->endOfDay();

        DB::transaction(function () use ($start, $end): void {
            // Two refreshes of one charity at the same moment run one after the other.
            Tenant::query()->whereKey(app(TenantManager::class)->idOrFail())->lockForUpdate()->first();

            $rows = Donation::query()
                ->whereBetween('paid_at', [$start, $end])
                ->selectRaw('currency, COUNT(*) as gifts, SUM(amount) as total')
                ->groupBy('currency')
                ->toBase()
                ->get();

            DailySummary::query()->whereDate('date', $start->toDateString())->delete();

            foreach ($rows as $row) {
                DailySummary::query()->create([
                    'date' => $start->toDateString(),
                    'currency' => (string) $row->currency,
                    'donations_count' => (int) $row->gifts,
                    'amount_total' => (int) $row->total,
                ]);
            }
        });
    }
}
