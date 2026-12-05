<?php

namespace App\Console\Commands;

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Enums\DonationFrequency;
use App\Domain\Donations\Models\RecurringDonation;
use App\Domain\Reporting\Actions\RefreshDailySummary;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Models\User;
use Carbon\CarbonPeriod;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * NFR-02 (Week 8): fill the database with load-test charities and many donations, so pages
 * can be measured at a realistic size. Rows are written in large batches (no model events,
 * no jobs), then the stored totals (donors, raised amounts, daily summaries) are computed
 * like the app would. Never in production; `--clean` removes everything it made.
 */
class LoadTestSeed extends Command
{
    public const SUBDOMAIN_PREFIX = 'load-';

    public const OWNER_EMAIL = 'loadtest-owner@example.test';

    private const BATCH = 1000;

    private const CAMPAIGNS_PER_CHARITY = 8;

    private const MONTHLY_GIFTS_PER_CHARITY = 25;

    /** On average every donor gives this many times. */
    private const DONATIONS_PER_DONOR = 4;

    private const DAYS = 365;

    private const FIRST_NAMES = ['Huda', 'Omar', 'Sara', 'Ahmad', 'Mona', 'Khaled', 'Lina', 'Yousef', 'Noor', 'Ali', 'Reem', 'Hassan'];

    private const LAST_NAMES = ['Ali', 'Saleh', 'Haddad', 'Nasser', 'Khalil', 'Odeh', 'Barakat', 'Hamdan', 'Shaheen', 'Awad'];

    protected $signature = 'loadtest:seed
        {--charities=20 : How many load-test charities}
        {--donations=500000 : Donations in total, spread over the charities}
        {--clean : Only remove the load-test data}';

    protected $description = 'Create load-test charities with many donations (never in production)';

    public function handle(TenantManager $tenants, RefreshDailySummary $refresh): int
    {
        if (app()->isProduction()) {
            $this->error('Load-test data is never created in production.');

            return self::FAILURE;
        }

        $this->clean();
        if ($this->option('clean')) {
            $this->info('Load-test data removed.');

            return self::SUCCESS;
        }

        $charities = max(1, (int) $this->option('charities'));
        $donationsPerCharity = intdiv(max(1, (int) $this->option('donations')), $charities);
        $owner = $this->owner();
        $started = microtime(true);

        $this->withProgressBar(range(1, $charities), function (int $number) use ($tenants, $refresh, $owner, $donationsPerCharity): void {
            $tenant = $this->charity($number, $owner, $tenants);

            $tenants->runAs($tenant, function () use ($tenant, $refresh, $donationsPerCharity): void {
                $campaigns = $this->campaigns($tenant);
                $donors = $this->donors($tenant, max(1, intdiv($donationsPerCharity, self::DONATIONS_PER_DONOR)));
                $this->donations($tenant, $campaigns, $donors, $donationsPerCharity);
                $this->monthlyGifts($tenant, $campaigns);
                $this->totals($tenant);

                foreach (CarbonPeriod::create(now('UTC')->subDays(self::DAYS)->startOfDay(), '1 day', now('UTC')->startOfDay()) as $day) {
                    $refresh->handle($day);
                }
            });
        });

        $this->newLine(2);
        $this->info(sprintf('%s donations in %d charities (%s%02d…) in %ds.',
            number_format($donationsPerCharity * $charities), $charities, self::SUBDOMAIN_PREFIX, 1, (int) (microtime(true) - $started)));
        $this->line('Owner of every load-test charity: '.self::OWNER_EMAIL.' (log in with `sail artisan loadtest:cookie`).');

        return self::SUCCESS;
    }

    private function clean(): void
    {
        $ids = Tenant::query()->where('subdomain', 'like', self::SUBDOMAIN_PREFIX.'%')->pluck('id');

        foreach ($ids as $id) {
            // Big tables first, in batches, so one DELETE never holds 500k rows.
            foreach (['tenant_daily_summaries', 'donations', 'recurring_donations', 'donors', 'campaigns'] as $table) {
                do {
                    $deleted = DB::table($table)->where('tenant_id', $id)->limit(10_000)->delete();
                } while ($deleted > 0);
            }
            DB::table('model_has_roles')->where('tenant_id', $id)->delete();
        }

        Tenant::query()->whereKey($ids)->delete();
        User::query()->where('email', self::OWNER_EMAIL)->delete();
    }

    private function owner(): User
    {
        $user = new User(['name' => 'Load Test Owner', 'email' => self::OWNER_EMAIL, 'password' => Str::random(40)]);
        $user->forceFill(['email_verified_at' => now(), 'locale' => 'en'])->save();

        return $user;
    }

    private function charity(int $number, User $owner, TenantManager $tenants): Tenant
    {
        $tenant = Tenant::query()->forceCreate([
            'name' => sprintf('Load test %02d', $number),
            'subdomain' => sprintf('%s%02d', self::SUBDOMAIN_PREFIX, $number),
            'status' => TenantStatus::Active,
            'settings' => ['locale' => 'ar', 'currency' => 'SAR', 'primary_color' => '#0f766e'],
            'onboarded_at' => now(),
            'trial_ends_at' => now()->addDays(14),
        ]);

        $owner->tenants()->attach($tenant);
        $tenants->runAs($tenant, function () use ($owner): void {
            $owner->assignRole(TenantRole::Owner->value);
        });

        return $tenant;
    }

    /**
     * @return list<int>
     */
    private function campaigns(Tenant $tenant): array
    {
        $ids = [];
        foreach (range(1, self::CAMPAIGNS_PER_CHARITY) as $number) {
            $campaign = new Campaign([
                'title' => ['ar' => "حملة {$number}", 'en' => "Campaign {$number}"],
                'description' => ['ar' => 'حملة لاختبار الأداء', 'en' => 'A campaign for load testing.'],
                'goal_amount' => 50_000_00 * $number,
                'ends_at' => now()->addMonths(6),
            ]);
            $campaign->forceFill(['currency' => 'SAR', 'status' => CampaignStatus::Published])->save();
            $ids[] = (int) $campaign->id;
        }

        return $ids;
    }

    /**
     * @return list<array{id: int, name: string, email: string}>
     */
    private function donors(Tenant $tenant, int $count): array
    {
        $now = now();
        foreach (array_chunk(range(1, $count), self::BATCH) as $numbers) {
            DB::table('donors')->insert(array_map(fn (int $n): array => [
                'tenant_id' => $tenant->id,
                'email' => "donor{$n}@load.example.test",
                'name' => self::FIRST_NAMES[$n % count(self::FIRST_NAMES)].' '.self::LAST_NAMES[intdiv($n, 7) % count(self::LAST_NAMES)],
                'created_at' => $now,
                'updated_at' => $now,
            ], $numbers));
        }

        /** @var list<array{id: int, name: string, email: string}> */
        return DB::table('donors')->where('tenant_id', $tenant->id)->orderBy('id')->get(['id', 'name', 'email'])
            ->map(fn (object $row): array => ['id' => (int) $row->id, 'name' => (string) $row->name, 'email' => (string) $row->email])
            ->all();
    }

    /**
     * @param  list<int>  $campaigns
     * @param  list<array{id: int, name: string, email: string}>  $donors
     */
    private function donations(Tenant $tenant, array $campaigns, array $donors, int $count): void
    {
        $now = now()->getTimestamp();
        $rows = [];

        for ($i = 1; $i <= $count; $i++) {
            $donor = $donors[mt_rand(0, count($donors) - 1)];
            $paidAt = date('Y-m-d H:i:s', $now - mt_rand(0, self::DAYS * 86_400));
            $rows[] = [
                'tenant_id' => $tenant->id,
                'campaign_id' => $campaigns[mt_rand(0, count($campaigns) - 1)],
                'donor_id' => $donor['id'],
                'amount' => mt_rand(1, 50) * 1000,
                'currency' => 'SAR',
                'frequency' => DonationFrequency::Once->value,
                'donor_name' => $donor['name'],
                'donor_email' => $donor['email'],
                'is_anonymous' => mt_rand(1, 20) === 1,
                'locale' => 'ar',
                'stripe_reference' => "load_{$tenant->id}_{$i}",
                'paid_at' => $paidAt,
                'created_at' => $paidAt,
                'updated_at' => $paidAt,
            ];

            if (count($rows) === self::BATCH || $i === $count) {
                DB::table('donations')->insert($rows);
                $rows = [];
            }
        }
    }

    /**
     * @param  list<int>  $campaigns
     */
    private function monthlyGifts(Tenant $tenant, array $campaigns): void
    {
        foreach (range(1, self::MONTHLY_GIFTS_PER_CHARITY) as $n) {
            RecurringDonation::query()->forceCreate([
                'tenant_id' => $tenant->id,
                'campaign_id' => $campaigns[$n % count($campaigns)],
                'amount' => mt_rand(1, 20) * 1000,
                'currency' => 'SAR',
                'donor_name' => 'Monthly donor '.$n,
                'donor_email' => "monthly{$n}@load.example.test",
                'stripe_subscription_id' => "sub_load_{$tenant->id}_{$n}",
                'status' => RecurringDonation::ACTIVE,
            ]);
        }
    }

    /**
     * The stored totals RecordDonation keeps up to date one gift at a time: donor counts and
     * dates, and each campaign's raised amount.
     */
    private function totals(Tenant $tenant): void
    {
        DB::table('donors')->where('tenant_id', $tenant->id)->update([
            'donations_count' => DB::raw('(SELECT COUNT(*) FROM donations WHERE donations.donor_id = donors.id)'),
            'first_donated_at' => DB::raw('(SELECT MIN(paid_at) FROM donations WHERE donations.donor_id = donors.id)'),
            'last_donated_at' => DB::raw('(SELECT MAX(paid_at) FROM donations WHERE donations.donor_id = donors.id)'),
        ]);

        DB::table('campaigns')->where('tenant_id', $tenant->id)->update([
            'raised_amount' => DB::raw('(SELECT COALESCE(SUM(amount), 0) FROM donations WHERE donations.campaign_id = campaigns.id)'),
        ]);
    }
}
