<?php

/*
| FR-22: the overview's donation numbers come from tenant_daily_summaries, kept up to date by a
| job per gift and a nightly safety net. Acceptance: they equal the raw sums of the donations.
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Models\Donation;
use App\Domain\Donations\Models\RecurringDonation;
use App\Domain\Donors\Models\Donor;
use App\Domain\Reporting\DonationStats;
use App\Domain\Reporting\Models\DailySummary;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(Donation::RECEIPT_DISK);
    Notification::fake();
    $this->travelTo(Carbon::parse('2026-03-15 12:00', 'UTC'));

    $this->tenant = Tenant::factory()->create(['subdomain' => 'sawt', 'settings' => ['locale' => 'en', 'currency' => 'SAR']]);
    $this->owner = addMember($this->tenant, TenantRole::Owner);
    $this->campaign = asTenant($this->tenant, fn () => Campaign::factory()->published()->create(['currency' => 'SAR']));
});

/**
 * Gifts around the month boundaries, in two currencies and from three people.
 */
function recordMarchGifts(Tenant $tenant, Campaign $campaign): void
{
    giveTo($tenant, $campaign, 'cs_feb', 7_000, 'old@example.com', paidAt: Carbon::parse('2026-02-28 23:59:59', 'UTC'));
    giveTo($tenant, $campaign, 'cs_1', 10_000, 'huda@example.com', paidAt: Carbon::parse('2026-03-01 00:00:00', 'UTC'));
    giveTo($tenant, $campaign, 'cs_2', 2_550, 'huda@example.com', paidAt: Carbon::parse('2026-03-14 09:00', 'UTC'));
    giveTo($tenant, $campaign, 'cs_3', 40_000, 'omar@example.com', paidAt: Carbon::parse('2026-03-15 11:00', 'UTC'));
    giveTo($tenant, $campaign, 'cs_usd', 2_000, 'omar@example.com', paidAt: Carbon::parse('2026-03-15 11:30', 'UTC'), currency: 'USD');
}

it('equals the raw sums of the donations', function () {
    recordMarchGifts($this->tenant, $this->campaign);
    asTenant($this->tenant, function () {
        RecurringDonation::factory()->create(['amount' => 5_000, 'currency' => 'SAR']);
        RecurringDonation::factory()->create(['amount' => 1_000, 'currency' => 'SAR', 'status' => RecurringDonation::CANCELLED]);
    });

    [$stats, $raw] = asTenant($this->tenant, fn () => [
        DonationStats::for($this->tenant),
        [
            'march' => (int) Donation::query()->where('currency', 'SAR')->whereBetween('paid_at', ['2026-03-01 00:00:00', '2026-03-31 23:59:59'])->sum('amount'),
            'february' => (int) Donation::query()->where('currency', 'SAR')->whereBetween('paid_at', ['2026-02-01 00:00:00', '2026-02-28 23:59:59'])->sum('amount'),
            'gifts' => Donation::query()->whereBetween('paid_at', ['2026-03-01 00:00:00', '2026-03-31 23:59:59'])->count(),
        ],
    ]);

    expect($stats->raisedThisMonth)->toBe($raw['march'])->toBe(52_550)
        ->and($stats->raisedLastMonth)->toBe($raw['february'])->toBe(7_000)
        ->and($stats->giftsThisMonth)->toBe($raw['gifts'])->toBe(4)
        ->and($stats->otherCurrencies)->toBe(['USD' => 2_000])
        ->and($stats->donorCount)->toBe(3)
        ->and($stats->newDonorsThisMonth)->toBe(2)
        ->and($stats->activeMonthlyGifts)->toBe(1)
        ->and($stats->monthlyIncome)->toBe(5_000);
});

it('shows the numbers on the overview', function () {
    recordMarchGifts($this->tenant, $this->campaign);

    $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')->assertOk()
        ->assertSee('Raised this month')
        ->assertSee(e(Money::format(52_550, 'SAR')), false)
        ->assertSee(e('Last month: '.Money::format(7_000, 'SAR')), false)
        ->assertSee(e(Money::format(2_000, 'USD')), false)
        ->assertSee('2 new this month')
        // Chart: the last 30 days in the charity currency (Feb 28 is within them, the USD gift is not).
        ->assertSee(e(Money::format(59_550, 'SAR').' from 4 gifts'), false)
        ->assertSee('<svg viewBox="0 0 298 120"', false)
        ->assertSee('Latest donations')
        ->assertSeeInOrder(['Huda Ali', e(Money::format(2_000, 'USD')), 'Huda Ali', e(Money::format(40_000, 'SAR'))], false);
});

it('fills days without gifts with zero in the chart series', function () {
    giveTo($this->tenant, $this->campaign, 'cs_x', 5_000, 'a@example.com', paidAt: Carbon::parse('2026-03-10 08:00', 'UTC'));

    $series = asTenant($this->tenant, fn () => DonationStats::daily($this->tenant, 30));

    expect($series)->toHaveCount(30)
        ->and($series[0]['date']->toDateString())->toBe('2026-02-14')
        ->and($series[29]['date']->toDateString())->toBe('2026-03-15')
        ->and(collect($series)->firstWhere(fn (array $day) => $day['date']->toDateString() === '2026-03-10'))->toMatchArray(['amount' => 5_000, 'gifts' => 1])
        ->and(array_sum(array_column($series, 'amount')))->toBe(5_000);
});

it('counts new donors and new monthly gifts per day for the stat card charts', function () {
    recordMarchGifts($this->tenant, $this->campaign);
    asTenant($this->tenant, function () {
        RecurringDonation::factory()->create(['created_at' => Carbon::parse('2026-03-15 08:00', 'UTC')]);
        RecurringDonation::factory()->create(['created_at' => Carbon::parse('2026-03-15 09:00', 'UTC')]);
        RecurringDonation::factory()->create(['created_at' => Carbon::parse('2026-01-01 09:00', 'UTC')]);
    });
    $otherCharity = Tenant::factory()->create();
    asTenant($otherCharity, fn () => RecurringDonation::factory()->create());

    [$donors, $monthly] = asTenant($this->tenant, fn () => [
        DonationStats::countsPerDay(Donor::query(), 'first_donated_at', 30),
        DonationStats::countsPerDay(RecurringDonation::query(), 'created_at', 30),
    ]);

    // Oldest first, Feb 14 → Mar 15: old@ on Feb 28 (index 14), huda@ on Mar 1 (15), omar@ on Mar 15 (29).
    expect($donors)->toHaveCount(30)->and(array_sum($donors))->toBe(3)
        ->and([$donors[14], $donors[15], $donors[29]])->toBe([1, 1, 1])
        ->and($monthly)->toHaveCount(30)->and(array_sum($monthly))->toBe(2)->and($monthly[29])->toBe(2);

    $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')->assertOk()
        ->assertSee('New donors per day, last 30 days')
        ->assertSee('aria-label="Dark mode"', false);
});

it('keeps one row per day and currency, however often a day is recomputed', function () {
    recordMarchGifts($this->tenant, $this->campaign);
    $before = asTenant($this->tenant, fn () => DailySummary::query()->orderBy('id')->get(['date', 'currency', 'donations_count', 'amount_total'])->toArray());

    $this->artisan('reporting:refresh-summaries --days=31')->assertSuccessful();
    $this->artisan('reporting:refresh-summaries --days=31')->assertSuccessful();

    $after = asTenant($this->tenant, fn () => DailySummary::query()->orderBy('date')->orderBy('currency')->get(['date', 'currency', 'donations_count', 'amount_total'])->toArray());
    // Feb 28, Mar 1, Mar 14, Mar 15 SAR, Mar 15 USD.
    expect($after)->toHaveCount(5)
        ->and(collect($after)->sortBy(['date', 'currency'])->values()->all())->toEqual(collect($before)->sortBy(['date', 'currency'])->values()->all())
        ->and(collect($after)->firstWhere('date', '2026-03-15T00:00:00.000000Z'))->toMatchArray(['currency' => 'SAR', 'donations_count' => 1, 'amount_total' => 40_000]);
});

it('rebuilds every day with --all, for each charity separately', function () {
    recordMarchGifts($this->tenant, $this->campaign);
    $fajr = Tenant::factory()->create(['subdomain' => 'fajr', 'settings' => ['currency' => 'SAR']]);
    giveTo($fajr, asTenant($fajr, fn () => Campaign::factory()->published()->create(['currency' => 'SAR'])), 'cs_f', 99_900, 'x@example.com',
        paidAt: Carbon::parse('2026-03-10', 'UTC'));
    DailySummary::withoutTenancy()->delete();

    $this->artisan('reporting:refresh-summaries --all')->assertSuccessful();

    expect(asTenant($this->tenant, fn () => DonationStats::for($this->tenant)->raisedThisMonth))->toBe(52_550)
        ->and(asTenant($fajr, fn () => DonationStats::for($fajr)->raisedThisMonth))->toBe(99_900);
});
