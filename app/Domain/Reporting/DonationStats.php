<?php

namespace App\Domain\Reporting;

use App\Domain\Donations\Models\RecurringDonation;
use App\Domain\Donors\Models\Donor;
use App\Domain\Reporting\Models\DailySummary;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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
     * All-time totals for the public site's trust section, from the daily summaries: the amount in the
     * charity's currency (or, when it has no gifts in it, in the currency it got most gifts in), the
     * number of gifts in every currency, and the number of donors.
     *
     * @return array{amount: int, currency: string, gifts: int, donors: int}
     */
    public static function allTime(Tenant $tenant): array
    {
        /** @var array<string, array{amount: int, gifts: int}> $byCurrency */
        $byCurrency = DailySummary::query()
            ->selectRaw('currency, SUM(amount_total) as amount, SUM(donations_count) as gifts')
            ->groupBy('currency')
            ->get()
            ->mapWithKeys(fn (DailySummary $row): array => [(string) $row->currency => [
                'amount' => (int) $row->getAttribute('amount'),
                'gifts' => (int) $row->getAttribute('gifts'),
            ]])
            ->all();

        $currency = $tenant->currency();
        if (! isset($byCurrency[$currency]) && $byCurrency !== []) {
            uasort($byCurrency, fn (array $a, array $b): int => $b['gifts'] <=> $a['gifts']);
            $currency = (string) array_key_first($byCurrency);
        }

        return [
            'amount' => $byCurrency[$currency]['amount'] ?? 0,
            'currency' => $currency,
            'gifts' => array_sum(array_column($byCurrency, 'gifts')),
            'donors' => Donor::query()->count(),
        ];
    }

    /**
     * What came in on each of the last `$days` (UTC) days in the charity's currency, oldest first,
     * days without gifts included (amount 0). For the overview chart.
     *
     * @return list<array{date: Carbon, amount: int, gifts: int}>
     */
    public static function daily(Tenant $tenant, int $days = 30, ?Carbon $now = null): array
    {
        $today = ($now ?? now())->copy()->utc()->startOfDay();
        $from = $today->copy()->subDays($days - 1);

        /** @var array<string, array{amount: int, gifts: int}> $rows */
        $rows = DailySummary::query()
            ->where('currency', $tenant->currency())
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $today->toDateString())
            ->get(['date', 'amount_total', 'donations_count'])
            ->mapWithKeys(fn (DailySummary $row): array => [$row->date->toDateString() => ['amount' => $row->amount_total, 'gifts' => $row->donations_count]])
            ->all();

        $series = [];
        for ($day = $from->copy(); $day->lte($today); $day->addDay()) {
            $series[] = ['date' => $day->copy(), ...($rows[$day->toDateString()] ?? ['amount' => 0, 'gifts' => 0])];
        }

        return $series;
    }

    /**
     * How many rows of `$query` have `$column` on each of the last `$days` (UTC) days, oldest first,
     * days without any included (0). For the overview's mini charts (new donors, new monthly gifts).
     *
     * @param  Builder<covariant Model>  $query
     * @return list<int>
     */
    public static function countsPerDay(Builder $query, string $column, int $days = 30, ?Carbon $now = null): array
    {
        $today = ($now ?? now())->copy()->utc()->startOfDay();
        $from = $today->copy()->subDays($days - 1);

        /** @var array<string, int> $counts */
        $counts = (clone $query)
            ->where($column, '>=', $from)
            ->where($column, '<', $today->copy()->addDay())
            ->toBase()
            ->selectRaw('DATE('.$query->getQuery()->getGrammar()->wrap($column).') as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();

        $series = [];
        for ($day = $from->copy(); $day->lte($today); $day->addDay()) {
            $series[] = $counts[$day->toDateString()] ?? 0;
        }

        return $series;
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
