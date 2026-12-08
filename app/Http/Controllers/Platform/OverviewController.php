<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Platform\Models\AdminAction;
use App\Domain\Platform\PlatformMetrics;
use App\Domain\Platform\PriceCatalog;
use App\Domain\Platform\SystemHealth;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;

/**
 * FR-24: the Super Admin's overview: charities, MRR, missing payments, donation volume,
 * new charities per day, trials ending soon, system health and recent admin actions.
 */
class OverviewController
{
    private const NEWEST_CHARITIES = 5;

    private const RECENT_ACTIONS = 5;

    public function __invoke(PriceCatalog $prices): View
    {
        $checks = SystemHealth::checks();

        return view('platform.overview', [
            'metrics' => PlatformMetrics::compute($prices),
            'newest' => Tenant::query()->withoutDemo()->latest()->latest('id')->limit(self::NEWEST_CHARITIES)->get(),
            'signups' => $this->signupsPerDay(PlatformMetrics::RECENT_DAYS),
            'trialsEnding' => PlatformMetrics::trialsEndingSoon(),
            'conversion' => PlatformMetrics::conversion(),
            'unverified' => PlatformMetrics::unverified(),
            'unverifiedCount' => Tenant::query()->where('status', TenantStatus::Pending)->count(),
            'health' => SystemHealth::overall($checks),
            'healthIssues' => count(array_filter($checks, fn (array $check): bool => $check['status'] !== SystemHealth::OK)),
            'recentActions' => AdminAction::query()->with(['admin', 'charity'])->latest('created_at')->latest('id')->limit(self::RECENT_ACTIONS)->get(),
        ]);
    }

    /**
     * New charities per UTC day, oldest first, today last; days without any are 0.
     *
     * @return list<array{date: Carbon, count: int}>
     */
    private function signupsPerDay(int $days): array
    {
        $since = now()->utc()->startOfDay()->subDays($days - 1);
        $counts = Tenant::query()->withoutDemo()->where('created_at', '>=', $since)->pluck('created_at')
            ->countBy(fn (mixed $createdAt): string => Carbon::parse($createdAt)->utc()->toDateString());

        $series = [];
        for ($offset = 0; $offset < $days; $offset++) {
            $day = $since->copy()->addDays($offset);
            $series[] = ['date' => $day, 'count' => (int) ($counts[$day->toDateString()] ?? 0)];
        }

        return $series;
    }
}
