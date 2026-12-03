<?php

namespace App\Console\Commands;

use App\Domain\Donations\Models\Donation;
use App\Domain\Reporting\Actions\RefreshDailySummary;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use Carbon\CarbonPeriod;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * FR-22 safety net: recompute the last days of every charity's dashboard summaries, in case a
 * job was lost. `--all` rebuilds each charity from its first donation.
 */
class RefreshSummaries extends Command
{
    protected $signature = 'reporting:refresh-summaries {--days=2 : How many days back, today included} {--all : Every day since the first donation}';

    protected $description = 'Recompute the daily donation summaries the dashboards read';

    public function handle(TenantManager $tenants, RefreshDailySummary $refresh): int
    {
        $days = max(1, (int) $this->option('days'));

        Tenant::query()->orderBy('id')->each(function (Tenant $tenant) use ($tenants, $refresh, $days): void {
            $tenants->runAs($tenant, function () use ($refresh, $days): void {
                $first = $this->option('all') ? Donation::query()->min('paid_at') : null;
                $from = $first !== null ? Carbon::parse((string) $first, 'UTC') : now('UTC')->subDays($days - 1);

                foreach (CarbonPeriod::create($from->startOfDay(), '1 day', now('UTC')->startOfDay()) as $day) {
                    $refresh->handle($day);
                }
            });
        });

        $this->info('Daily summaries refreshed.');

        return self::SUCCESS;
    }
}
