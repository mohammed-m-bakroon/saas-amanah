<?php

namespace App\Domain\Platform;

use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Plan;
use App\Domain\Reporting\Models\DailySummary;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * FR-24: the platform numbers of the Super Admin overview, across every charity.
 *
 * MRR = monthly value of subscriptions that are billing now (active or past due, not set to
 * end), in the billing currency. Trials and subscriptions cancelled at period end don't count.
 * The demo charity (DemoCharity) is left out of every number.
 */
final readonly class PlatformMetrics
{
    /** Stripe statuses of a subscription that is still billed every period. */
    public const BILLING_STATUSES = ['active', 'past_due'];

    /** Stripe statuses of a payment that is missing. */
    public const PAST_DUE_STATUSES = ['past_due', 'unpaid'];

    public const RECENT_DAYS = 30;

    /** Trials ending within this many days are listed on the overview. */
    public const TRIAL_ENDING_DAYS = 7;

    /** Months of sign-ups shown in the trial → paid chart. */
    public const CONVERSION_MONTHS = 6;

    /**
     * @param  array<string, int>  $charitiesByStatus  TenantStatus value => count
     * @param  Collection<int, array{tenant: Tenant, plan: Plan|null, status: string, since: Carbon|null, graceEndsAt: Carbon|null}>  $pastDue
     * @param  array<string, int>  $donations  last RECENT_DAYS days, currency => minor units
     */
    public function __construct(
        public array $charitiesByStatus,
        public int $charityCount,
        public int $newCharities,
        public int $onTrial,
        public int $paying,
        public int $mrr,
        public bool $mrrEstimated,
        public string $currency,
        public Collection $pastDue,
        public array $donations,
    ) {}

    public static function compute(PriceCatalog $prices): self
    {
        /** @var array<string, int> $byStatus */
        $byStatus = Tenant::query()->withoutDemo()->selectRaw('status, count(*) as total')->groupBy('status')
            ->pluck('total', 'status')->map(fn (mixed $total): int => (int) $total)->all();

        $billing = self::subscriptions()->whereIn('stripe_status', self::BILLING_STATUSES)->whereNull('ends_at')->with('items')->get();

        $mrr = 0.0;
        $estimated = false;
        foreach ($billing as $subscription) {
            foreach ($subscription->items as $item) {
                $value = $prices->monthlyAmount((string) $item->getAttribute('stripe_price'), (string) $item->getAttribute('stripe_product'));
                $mrr += $value['amount'] * max(1, (int) $item->getAttribute('quantity'));
                $estimated = $estimated || $value['estimated'];
            }
        }

        return new self(
            charitiesByStatus: $byStatus,
            charityCount: array_sum($byStatus),
            newCharities: Tenant::query()->withoutDemo()->where('created_at', '>=', now()->subDays(self::RECENT_DAYS))->count(),
            onTrial: self::onFreeTrial()->count(),
            paying: $billing->pluck('tenant_id')->unique()->count(),
            mrr: (int) round($mrr),
            mrrEstimated: $estimated,
            currency: strtoupper(Plan::currency()),
            pastDue: self::pastDue(),
            donations: self::donationTotals(),
        );
    }

    /**
     * Donations of the last RECENT_DAYS days across every charity, per currency (minor units).
     *
     * @return array<string, int>
     */
    public static function donationTotals(): array
    {
        return DemoCharity::leaveOut(DailySummary::withoutTenancy())
            ->whereDate('date', '>=', now()->subDays(self::RECENT_DAYS - 1)->toDateString())
            ->selectRaw('currency, SUM(amount_total) as total')->groupBy('currency')->orderBy('currency')
            ->toBase()->pluck('total', 'currency')->map(fn (mixed $total): int => (int) $total)->all();
    }

    /**
     * Charities whose subscription payment is missing, longest first, with the day their grace
     * period ends (FR-10).
     *
     * @return Collection<int, array{tenant: Tenant, plan: Plan|null, status: string, since: Carbon|null, graceEndsAt: Carbon|null}>
     */
    private static function pastDue(): Collection
    {
        $graceDays = (int) config('billing.grace_days');

        return self::subscriptions()->whereIn('stripe_status', self::PAST_DUE_STATUSES)
            ->with(['items', 'tenant'])->get()
            ->filter(fn (Subscription $subscription): bool => $subscription->tenant !== null)
            ->map(function (Subscription $subscription) use ($graceDays): array {
                /** @var Tenant $tenant */
                $tenant = $subscription->tenant;

                return [
                    'tenant' => $tenant,
                    'plan' => Plan::forProduct($subscription->items->first()?->getAttribute('stripe_product')),
                    'status' => $subscription->stripe_status,
                    'since' => $tenant->past_due_at,
                    'graceEndsAt' => $tenant->past_due_at?->copy()->addDays($graceDays),
                ];
            })
            ->sortBy(fn (array $row): int => $row['since']?->getTimestamp() ?? PHP_INT_MAX)
            ->values();
    }

    /**
     * Charities on the free trial whose trial ends within $days days, soonest first (FR-24),
     * so the Super Admin can reach them before they become read-only.
     *
     * @return Collection<int, Tenant>
     */
    public static function trialsEndingSoon(int $days = self::TRIAL_ENDING_DAYS, int $limit = 10): Collection
    {
        return self::onFreeTrial()->where('trial_ends_at', '<=', now()->addDays($days))
            ->whereIn('status', [TenantStatus::Active, TenantStatus::ReadOnly])
            ->orderBy('trial_ends_at')->limit($limit)->get();
    }

    /**
     * Charities that registered but never verified their email (FR-02), oldest first.
     *
     * @return Collection<int, Tenant>
     */
    public static function unverified(int $limit = 5): Collection
    {
        return Tenant::query()->withoutDemo()->where('status', TenantStatus::Pending)->oldest()->oldest('id')->limit($limit)->get();
    }

    /**
     * Trial → paid (FR-24): of the verified charities, how many ever started a subscription,
     * overall and per month of sign-up (the last $months months, oldest first).
     *
     * @return array{total: int, paid: int, rate: float|null, months: list<array{month: Carbon, signups: int, paid: int}>}
     */
    public static function conversion(int $months = self::CONVERSION_MONTHS): array
    {
        $verified = fn (): Builder => Tenant::query()->withoutDemo()->where('status', '!=', TenantStatus::Pending);
        $everPaid = fn (Builder $query) => $query->withoutGlobalScope(TenantScope::class);

        $total = $verified()->count();
        $paid = $verified()->whereHas('subscriptions', $everPaid)->count();

        $start = now()->utc()->startOfMonth()->subMonths($months - 1);
        $recent = $verified()->where('created_at', '>=', $start)
            ->withExists(['subscriptions as has_paid' => $everPaid])->get(['id', 'created_at']);

        $series = [];
        for ($offset = 0; $offset < $months; $offset++) {
            $month = $start->copy()->addMonths($offset);
            $cohort = $recent->filter(fn (Tenant $tenant): bool => $tenant->created_at?->utc()->isSameMonth($month) ?? false);
            $series[] = [
                'month' => $month,
                'signups' => $cohort->count(),
                'paid' => $cohort->filter(fn (Tenant $tenant): bool => (bool) $tenant->getAttribute('has_paid'))->count(),
            ];
        }

        return ['total' => $total, 'paid' => $paid, 'rate' => $total > 0 ? $paid / $total : null, 'months' => $series];
    }

    /**
     * Charities on Cashier's generic trial, without a subscription that bills or trials.
     *
     * @return Builder<Tenant>
     */
    private static function onFreeTrial(): Builder
    {
        return Tenant::query()->withoutDemo()->where('trial_ends_at', '>', now())
            ->whereDoesntHave('subscriptions', fn (Builder $query) => $query->withoutGlobalScope(TenantScope::class)
                ->whereIn('stripe_status', [...self::BILLING_STATUSES, 'trialing']));
    }

    /**
     * @return Builder<Subscription>
     */
    private static function subscriptions(): Builder
    {
        return Subscription::withoutTenancy()->where('type', 'default');
    }
}
