<?php

namespace App\Domain\Reporting;

use App\Domain\Donations\Models\RecurringDonation;
use App\Domain\Donors\Models\Donor;
use App\Domain\Reporting\Models\DailySummary;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Support\Carbon;

/**
 * FR-22: the donation numbers of the charity's overview, for the bound charity. Money comes from
 * the daily summaries (a month = at most 31 rows per currency); donors and monthly gifts are
 * indexed counts. Months are UTC months, like the summaries.
 */
final readonly class DonationStats
{
    /**
     * @param  array<string, int>  $otherCurrencies  this month's totals in currencies other than the charity's
     */
    public function __construct(
        public string $currency,
        public int $raisedThisMonth,
        public int $giftsThisMonth,
        public int $raisedLastMonth,
        public array $otherCurrencies,
        public int $donorCount,
        public int $newDonorsThisMonth,
        public int $activeMonthlyGifts,
        public int $monthlyIncome,
    ) {}

    public static function for(Tenant $tenant, ?Carbon $now = null): self
    {
        $now = ($now ?? now())->copy()->utc();
        $currency = $tenant->currency();
        $monthStart = $now->copy()->startOfMonth();

        $thisMonth = self::totalsBetween($monthStart, $now->copy()->endOfMonth());
        $lastMonth = self::totalsBetween($monthStart->copy()->subMonthNoOverflow(), $monthStart->copy()->subDay()->endOfDay());

        $monthly = RecurringDonation::query()->where('status', RecurringDonation::ACTIVE);

        return new self(
            currency: $currency,
            raisedThisMonth: $thisMonth[$currency]['amount'] ?? 0,
            giftsThisMonth: array_sum(array_column($thisMonth, 'gifts')),
            raisedLastMonth: $lastMonth[$currency]['amount'] ?? 0,
            otherCurrencies: array_map(fn (array $total): int => $total['amount'], array_diff_key($thisMonth, [$currency => true])),
            donorCount: Donor::query()->count(),
            newDonorsThisMonth: Donor::query()->where('first_donated_at', '>=', $monthStart)->count(),
            activeMonthlyGifts: (clone $monthly)->count(),
            monthlyIncome: (int) (clone $monthly)->where('currency', $currency)->sum('amount'),
        );
    }

    /**
     * @return array<string, array{amount: int, gifts: int}>
     */
    private static function totalsBetween(Carbon $from, Carbon $to): array
    {
        return DailySummary::query()
            // whereDate, not whereBetween: SQLite keeps the cast date as "Y-m-d 00:00:00".
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->selectRaw('currency, SUM(amount_total) as amount, SUM(donations_count) as gifts')
            ->groupBy('currency')
            ->orderBy('currency')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->currency => ['amount' => (int) $row->amount, 'gifts' => (int) $row->gifts]])
            ->all();
    }
}
