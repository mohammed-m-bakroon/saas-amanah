<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Donations\Models\Donation;
use App\Domain\Platform\DemoCharity;
use App\Domain\Platform\PlatformMetrics;
use App\Domain\Reporting\Models\DailySummary;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Scopes\TenantScope;
use Illuminate\Contracts\View\View;

/**
 * FR-24: donations across every charity — the latest gifts (cursor pages) and the charities that
 * raised the most in the last 30 days (from tenant_daily_summaries). Donors are shown by their
 * public name, so anonymous gifts stay anonymous here too.
 */
class DonationsController
{
    private const PER_PAGE = 25;

    private const TOP_CHARITIES = 5;

    public function __invoke(): View
    {
        $since = now()->subDays(PlatformMetrics::RECENT_DAYS - 1)->toDateString();

        $top = DemoCharity::leaveOut(DailySummary::withoutTenancy())->whereDate('date', '>=', $since)
            ->selectRaw('tenant_id, currency, SUM(amount_total) as total, SUM(donations_count) as gifts')
            ->groupBy('tenant_id', 'currency')->orderByDesc('total')->limit(self::TOP_CHARITIES)
            ->toBase()->get();
        $charities = Tenant::query()->whereKey($top->pluck('tenant_id')->all())->get()->keyBy('id');

        return view('platform.donations', [
            'donations' => DemoCharity::leaveOut(Donation::withoutTenancy())
                ->with(['tenant', 'campaign' => fn ($query) => $query->withoutGlobalScope(TenantScope::class)])
                ->orderByDesc('paid_at')->orderByDesc('id')
                ->cursorPaginate(self::PER_PAGE),
            'topCharities' => $top->map(fn (object $row): array => [
                'tenant' => $charities->get($row->tenant_id),
                'currency' => (string) $row->currency,
                'total' => (int) $row->total,
                'gifts' => (int) $row->gifts,
            ])->filter(fn (array $row): bool => $row['tenant'] !== null)->values(),
            'totals' => PlatformMetrics::donationTotals(),
        ]);
    }
}
