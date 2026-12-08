<?php

namespace App\Console\Commands;

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Accounts\Models\Invitation;
use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Campaigns\Models\CampaignUpdate;
use App\Domain\Donations\Enums\DonationFrequency;
use App\Domain\Donations\Models\RecurringDonation;
use App\Domain\Platform\DemoCharity;
use App\Domain\Reporting\Actions\RefreshDailySummary;
use App\Domain\Reporting\Enums\ActivityAction;
use App\Domain\Reporting\Models\Activity;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Week 8: builds the public demo charity (subdomain `tenancy.demo_subdomain`) with a team,
 * campaigns in both languages, a few months of donations, monthly gifts, campaign updates,
 * an activity log and public site content. Running it again rebuilds the same charity from
 * scratch (the same numbers every time, dated from today), so the daily `--refresh` run keeps
 * "this month" current. Visitors can only look (DemoCharity, ReadOnlyGuard).
 */
class DemoSeed extends Command
{
    /** Same random numbers on every run, so the demo always shows the same totals. */
    private const SEED = 2026;

    private const DONOR_POOL = 420;

    private const MONTHLY_GIFTS = 18;

    private const CANCELLED_MONTHLY_GIFTS = 2;

    private const DAYS = 90;

    /** One-time gift sizes in dollars and how often each is chosen. */
    private const GIFT_SIZES = [10 => 8, 25 => 22, 50 => 30, 100 => 22, 250 => 10, 500 => 5, 1000 => 3];

    private const FIRST_NAMES = ['Sarah', 'Omar', 'Fatima', 'James', 'Huda', 'Yusuf', 'Emily', 'Khaled', 'Maryam', 'Daniel', 'Aisha', 'Hassan', 'Laila', 'Adam', 'Reem', 'Tariq', 'Hannah', 'Bilal', 'Zainab', 'Michael'];

    private const LAST_NAMES = ['Haddad', 'Johnson', 'Al-Amin', 'Rahman', 'Nasser', 'Khalil', 'Smith', 'Barakat', 'Odeh', 'Hamdan', 'Chowdhury', 'Saleh', 'Brown', 'Shaheen', 'Awad', 'Malik'];

    private const ARABIC_FIRST_NAMES = ['أحمد', 'فاطمة', 'محمد', 'نور', 'خالد', 'سلمى', 'يوسف', 'ريم', 'عمر', 'هدى'];

    private const ARABIC_LAST_NAMES = ['العلي', 'الحداد', 'الخطيب', 'النجار', 'السعدي', 'الزعبي', 'المصري', 'الشامي'];

    /** @var array<int, int> campaign id => the total its gifts add up to */
    private array $targets = [];

    /** @var array<int, CarbonImmutable> campaign id => when it started */
    private array $starts = [];

    protected $signature = 'demo:seed
        {--refresh : Only rebuild the demo charity when it already exists (the daily scheduled run)}';

    protected $description = 'Build (or rebuild) the public demo charity that visitors can look at';

    public function handle(TenantManager $tenants, RefreshDailySummary $refresh): int
    {
        $tenant = Tenant::query()->where('subdomain', DemoCharity::subdomain())->first();

        if ($tenant === null && $this->option('refresh')) {
            $this->line('There is no demo charity, so there is nothing to refresh.');

            return self::SUCCESS;
        }

        mt_srand(self::SEED);
        $today = CarbonImmutable::now('UTC');

        $tenant = $this->charity($tenant, $today);
        $this->wipe($tenant);
        $team = $this->team($tenant, $tenants);

        $tenants->runAs($tenant, function () use ($tenant, $team, $today, $refresh): void {
            $campaigns = $this->campaigns($today);
            $donors = $this->donors($tenant);
            $this->monthlyGifts($tenant, $campaigns, $donors, $today);
            $this->oneTimeGifts($tenant, $campaigns, $donors, $today);
            $this->totals($tenant);
            $this->updates($campaigns, $team, $today);
            $this->invitation($team['owner'], $today);
            $this->activity($campaigns, $team, $today);

            foreach (CarbonPeriod::create($today->subDays(self::DAYS)->startOfDay(), '1 day', $today->startOfDay()) as $day) {
                $refresh->handle(Carbon::instance($day));
            }
        });

        $this->info("Demo charity ready: {$tenant->url()}");
        $this->line('Visitors open its dashboard with "Try the demo" on the login page; nothing can be changed there.');

        return self::SUCCESS;
    }

    private function charity(?Tenant $tenant, CarbonImmutable $today): Tenant
    {
        $tenant ??= new Tenant;
        $tenant->forceFill([
            'name' => 'Al-Noor Community Aid',
            'subdomain' => DemoCharity::subdomain(),
            'status' => TenantStatus::Active,
            'settings' => ['locale' => 'en', 'currency' => 'USD', 'site' => $this->site()],
            'onboarded_at' => $today->subDays(self::DAYS + 5),
            // A long free trial: the demo keeps its plan without a Stripe subscription.
            'trial_ends_at' => $today->addYear(),
            'suspended_at' => null,
            'suspension_reason' => null,
            'past_due_at' => null,
        ])->save();

        return $tenant;
    }

    /**
     * Removes everything the charity owns (every table with a tenant_id), keeping the tenant row
     * itself, so the charity keeps its id and visitors' sessions stay valid.
     */
    private function wipe(Tenant $tenant): void
    {
        Schema::withoutForeignKeyConstraints(function () use ($tenant): void {
            foreach (Schema::getTables() as $table) {
                if (Schema::hasColumn($table['name'], 'tenant_id')) {
                    DB::table($table['name'])->where('tenant_id', $tenant->id)->delete();
                }
            }
        });
    }

    /**
     * @return array{owner: User, admin: User, accountant: User}
     */
    private function team(Tenant $tenant, TenantManager $tenants): array
    {
        $members = [
            'owner' => [DemoCharity::OWNER_EMAIL, 'Layla Haddad', TenantRole::Owner],
            'admin' => [DemoCharity::ADMIN_EMAIL, 'Omar Saleh', TenantRole::Admin],
            'accountant' => [DemoCharity::ACCOUNTANT_EMAIL, 'Noor Khalil', TenantRole::Accountant],
        ];

        $team = [];
        foreach ($members as $key => [$email, $name, $role]) {
            $user = User::query()->firstOrNew(['email' => $email]);
            // Nobody knows the password: visitors come in through "Try the demo" (Owner only).
            $user->forceFill(['name' => $name, 'password' => Str::random(40), 'email_verified_at' => now(), 'locale' => 'en'])->save();
            $user->tenants()->attach($tenant);
            $tenants->runAs($tenant, function () use ($user, $role): void {
                $user->assignRole($role->value);
            });
            $user->forgetMemberships();
            $team[$key] = $user;
        }

        /** @var array{owner: User, admin: User, accountant: User} $team */
        return $team;
    }

    /**
     * @return array<string, Campaign>
     */
    private function campaigns(CarbonImmutable $today): array
    {
        $definitions = [
            'winter' => [
                'title' => ['en' => 'Winter Warmth for 300 Families', 'ar' => 'دفء الشتاء لـ 300 أسرة'],
                'description' => [
                    'en' => "Every winter, families in our neighbourhood face freezing nights without heating, blankets or warm clothes.\n\nEach family receives a winter kit: two heavy blankets, warm clothes for the children and a heater with fuel for the coldest months. $200 covers one family's kit.",
                    'ar' => "في كل شتاء تواجه أسر في حيّنا ليالي باردة دون تدفئة أو أغطية أو ملابس دافئة.\n\nتحصل كل أسرة على حقيبة شتاء: بطانيتان ثقيلتان وملابس دافئة للأطفال ومدفأة مع وقودها لأشد الشهور برداً. 200 دولار تغطي حقيبة أسرة واحدة.",
                ],
                'goal' => 60_000, 'target' => 41_800, 'started' => 75, 'ends' => 25, 'status' => CampaignStatus::Published,
            ],
            'water' => [
                'title' => ['en' => 'Clean Water for Rural Villages', 'ar' => 'مياه نظيفة للقرى الريفية'],
                'description' => [
                    'en' => "Three villages in the valley still walk two hours a day to fetch water that is not safe to drink.\n\nWe are drilling two wells with solar pumps and training local volunteers to keep them running. Every donation brings clean water closer to 1,200 people.",
                    'ar' => "ما زالت ثلاث قرى في الوادي تمشي ساعتين يومياً لجلب مياه غير صالحة للشرب.\n\nنحفر بئرين بمضخات تعمل بالطاقة الشمسية وندرّب متطوعين محليين على صيانتهما. كل تبرع يقرّب المياه النظيفة من 1200 شخص.",
                ],
                'goal' => 120_000, 'target' => 53_400, 'started' => 90, 'ends' => 60, 'status' => CampaignStatus::Published,
            ],
            'school' => [
                'title' => ['en' => 'Back to School: Supplies for 500 Children', 'ar' => 'العودة إلى المدرسة: لوازم لـ 500 طفل'],
                'description' => [
                    'en' => "A school bag with notebooks, pens, a geometry set and a winter jacket costs $45.\n\nHelp us make sure no child in our community starts the school year without the basics.",
                    'ar' => "حقيبة مدرسية فيها دفاتر وأقلام وأدوات هندسة ومعطف شتوي تكلّف 45 دولاراً.\n\nساعدنا لكي لا يبدأ أي طفل في مجتمعنا عامه الدراسي دون الأساسيات.",
                ],
                'goal' => 25_000, 'target' => 22_150, 'started' => 45, 'ends' => 12, 'status' => CampaignStatus::Published,
            ],
            'ramadan' => [
                'title' => ['en' => 'Ramadan Food Baskets', 'ar' => 'سلال رمضان الغذائية'],
                'description' => [
                    'en' => "A food basket of rice, flour, oil, lentils, dates and tea feeds a family of five for the month.\n\nThanks to you, we packed and delivered 800 baskets this year.",
                    'ar' => "سلة غذائية فيها أرز وطحين وزيت وعدس وتمر وشاي تكفي أسرة من خمسة أفراد طوال الشهر.\n\nبفضلكم جهّزنا ووزّعنا 800 سلة هذا العام.",
                ],
                'goal' => 40_000, 'target' => 43_900, 'started' => 90, 'ends' => -20, 'status' => CampaignStatus::Completed,
            ],
            'clinic' => [
                'title' => ['en' => 'A Mobile Clinic for Elderly Neighbours', 'ar' => 'عيادة متنقلة لكبار السن'],
                'description' => [
                    'en' => 'A van with a nurse and basic equipment that visits elderly neighbours who cannot reach a clinic.',
                    'ar' => 'سيارة مجهزة مع ممرضة تزور كبار السن الذين لا يستطيعون الوصول إلى عيادة.',
                ],
                'goal' => 80_000, 'target' => 0, 'started' => 6, 'ends' => 120, 'status' => CampaignStatus::Draft,
            ],
        ];

        $campaigns = [];
        foreach ($definitions as $key => $definition) {
            $campaign = new Campaign([
                'title' => $definition['title'],
                'description' => $definition['description'],
                'goal_amount' => $definition['goal'] * 100,
                'ends_at' => $today->addDays($definition['ends'])->endOfDay(),
            ]);
            $created = $today->subDays($definition['started'])->setTime(9, 30);
            $campaign->forceFill([
                'currency' => 'USD',
                'status' => $definition['status'],
                'created_at' => $created,
                'updated_at' => $created,
            ])->save();
            $this->targets[$campaign->id] = $definition['target'] * 100;
            $this->starts[$campaign->id] = $created;
            $campaigns[$key] = $campaign;
        }

        return $campaigns;
    }

    /**
     * @return list<array{id: int, name: string, email: string, locale: string}>
     */
    private function donors(Tenant $tenant): array
    {
        $rows = [];
        $now = now();
        for ($n = 1; $n <= self::DONOR_POOL; $n++) {
            $arabic = $n % 4 === 0;
            $name = $arabic
                ? self::ARABIC_FIRST_NAMES[mt_rand(0, count(self::ARABIC_FIRST_NAMES) - 1)].' '.self::ARABIC_LAST_NAMES[mt_rand(0, count(self::ARABIC_LAST_NAMES) - 1)]
                : self::FIRST_NAMES[mt_rand(0, count(self::FIRST_NAMES) - 1)].' '.self::LAST_NAMES[mt_rand(0, count(self::LAST_NAMES) - 1)];
            $email = $arabic ? "donor{$n}@example.com" : Str::slug($name, '.').".{$n}@example.com";
            $rows[] = ['tenant_id' => $tenant->id, 'email' => $email, 'name' => $name, 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('donors')->insert($rows);

        /** @var list<array{id: int, name: string, email: string, locale: string}> */
        return DB::table('donors')->where('tenant_id', $tenant->id)->orderBy('id')->get(['id', 'name', 'email'])
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'email' => (string) $row->email,
                'locale' => preg_match('/\p{Arabic}/u', (string) $row->name) === 1 ? 'ar' : 'en',
            ])
            ->all();
    }

    /**
     * Monthly gifts with up to three payments each (one per 30 days), on the open campaigns.
     *
     * @param  array<string, Campaign>  $campaigns
     * @param  list<array{id: int, name: string, email: string, locale: string}>  $donors
     */
    private function monthlyGifts(Tenant $tenant, array $campaigns, array $donors, CarbonImmutable $today): void
    {
        $open = [$campaigns['winter'], $campaigns['water'], $campaigns['school']];
        $total = self::MONTHLY_GIFTS + self::CANCELLED_MONTHLY_GIFTS;

        for ($n = 1; $n <= $total; $n++) {
            $donor = $donors[$n * 7 % count($donors)];
            $campaign = $open[$n % count($open)];
            $amount = [20, 30, 50, 50, 100][mt_rand(0, 4)] * 100;
            $cancelled = $n > self::MONTHLY_GIFTS;
            $firstPaid = $today->subDays(mt_rand(5, 85))->setTime(mt_rand(7, 22), mt_rand(0, 59));
            if ($firstPaid->lessThan($this->starts[$campaign->id])) {
                $firstPaid = $this->starts[$campaign->id]->addDays(mt_rand(1, 5));
            }

            $gift = RecurringDonation::query()->forceCreate([
                'tenant_id' => $tenant->id,
                'campaign_id' => $campaign->id,
                'amount' => $amount,
                'currency' => 'USD',
                'donor_name' => $donor['name'],
                'donor_email' => $donor['email'],
                'is_anonymous' => $n % 6 === 0,
                'locale' => $donor['locale'],
                'stripe_subscription_id' => "sub_demo_{$n}",
                'status' => $cancelled ? RecurringDonation::CANCELLED : RecurringDonation::ACTIVE,
                'cancelled_at' => $cancelled ? $today->subDays(3) : null,
                'created_at' => $firstPaid,
                'updated_at' => $firstPaid,
            ]);

            $rows = [];
            for ($paid = $firstPaid, $month = 1; $paid->lessThanOrEqualTo($today) && ! ($cancelled && $month > 1); $paid = $paid->addDays(30), $month++) {
                $rows[] = $this->donationRow($tenant, $campaign, $donor, $amount, $paid, "in_demo_{$n}_{$month}", DonationFrequency::Monthly, (bool) $gift->is_anonymous, (int) $gift->id);
            }
            DB::table('donations')->insert($rows);
        }
    }

    /**
     * One-time gifts on each campaign until it reaches its demo total, more of them recently.
     *
     * @param  array<string, Campaign>  $campaigns
     * @param  list<array{id: int, name: string, email: string, locale: string}>  $donors
     */
    private function oneTimeGifts(Tenant $tenant, array $campaigns, array $donors, CarbonImmutable $today): void
    {
        $sizes = [];
        foreach (self::GIFT_SIZES as $dollars => $weight) {
            array_push($sizes, ...array_fill(0, $weight, $dollars * 100));
        }

        $number = 0;
        foreach ($campaigns as $campaign) {
            $target = $this->targets[$campaign->id];
            $raised = (int) DB::table('donations')->where('campaign_id', $campaign->id)->sum('amount');
            $start = $this->starts[$campaign->id]->getTimestamp();
            $end = min($today->getTimestamp(), $campaign->ends_at->getTimestamp());
            $rows = [];

            while ($raised < $target) {
                $number++;
                $amount = $sizes[mt_rand(0, count($sizes) - 1)];
                // sqrt() leans the dates towards the end: campaigns gather pace as they are shared.
                $paidAt = CarbonImmutable::createFromTimestamp((int) ($start + ($end - $start) * sqrt(mt_rand() / mt_getrandmax())), 'UTC');
                $rows[] = $this->donationRow($tenant, $campaign, $donors[mt_rand(0, count($donors) - 1)], $amount, $paidAt, "cs_demo_{$number}", DonationFrequency::Once, mt_rand(1, 8) === 1);
                $raised += $amount;
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('donations')->insert($chunk);
            }
        }
    }

    /**
     * @param  array{id: int, name: string, email: string, locale: string}  $donor
     * @return array<string, mixed>
     */
    private function donationRow(Tenant $tenant, Campaign $campaign, array $donor, int $amount, CarbonImmutable $paidAt, string $reference, DonationFrequency $frequency, bool $anonymous, ?int $recurringId = null): array
    {
        return [
            'tenant_id' => $tenant->id,
            'campaign_id' => $campaign->id,
            'donor_id' => $donor['id'],
            'recurring_donation_id' => $recurringId,
            'amount' => $amount,
            'currency' => 'USD',
            'frequency' => $frequency->value,
            'donor_name' => $donor['name'],
            'donor_email' => $donor['email'],
            'is_anonymous' => $anonymous,
            'locale' => $donor['locale'],
            'stripe_reference' => $reference,
            'paid_at' => $paidAt->toDateTimeString(),
            'created_at' => $paidAt->toDateTimeString(),
            'updated_at' => $paidAt->toDateTimeString(),
        ];
    }

    /**
     * The stored totals RecordDonation keeps current one gift at a time (as in loadtest:seed).
     */
    private function totals(Tenant $tenant): void
    {
        DB::table('donors')->where('tenant_id', $tenant->id)->update([
            'donations_count' => DB::raw('(SELECT COUNT(*) FROM donations WHERE donations.donor_id = donors.id)'),
            'first_donated_at' => DB::raw('(SELECT MIN(paid_at) FROM donations WHERE donations.donor_id = donors.id)'),
            'last_donated_at' => DB::raw('(SELECT MAX(paid_at) FROM donations WHERE donations.donor_id = donors.id)'),
        ]);
        // A donor nobody picked would show "0 gifts": the demo lists only people who gave.
        DB::table('donors')->where('tenant_id', $tenant->id)->where('donations_count', 0)->delete();

        DB::table('campaigns')->where('tenant_id', $tenant->id)->update([
            'raised_amount' => DB::raw('(SELECT COALESCE(SUM(amount), 0) FROM donations WHERE donations.campaign_id = campaigns.id)'),
        ]);
    }

    /**
     * @param  array<string, Campaign>  $campaigns
     * @param  array{owner: User, admin: User, accountant: User}  $team
     */
    private function updates(array $campaigns, array $team, CarbonImmutable $today): void
    {
        $updates = [
            ['water', 'admin', 40, 'Drilling has started on the first well', 'بدأ حفر البئر الأولى',
                'The drilling team reached the first village this week. The well should reach water at about 120 metres.',
                'وصل فريق الحفر إلى القرية الأولى هذا الأسبوع. من المتوقع الوصول إلى الماء على عمق 120 متراً تقريباً.'],
            ['winter', 'owner', 30, 'The first 120 families received their winter kits', 'استلمت أول 120 أسرة حقائب الشتاء',
                'Our volunteers packed and delivered 120 kits on Saturday. Thank you to everyone who gave and to the 40 volunteers who helped.',
                'جهّز متطوعونا ووزّعوا 120 حقيبة يوم السبت. شكراً لكل من تبرّع وللمتطوعين الأربعين الذين ساعدوا.'],
            ['ramadan', 'owner', 15, 'All 800 baskets delivered: thank you!', 'وُزّعت السلال الـ 800 كلها: شكراً لكم!',
                'Every basket reached a family before the last ten days of Ramadan. The full report with receipts is on its way.',
                'وصلت كل سلة إلى أسرة قبل العشر الأواخر من رمضان. التقرير الكامل مع الإيصالات قادم قريباً.'],
            ['winter', 'admin', 5, 'Heaters delivered to the mountain villages', 'وصلت المدافئ إلى القرى الجبلية',
                'Despite the snow, the truck reached all three mountain villages. 85 more families are now warm at night.',
                'رغم الثلج وصلت الشاحنة إلى القرى الجبلية الثلاث. 85 أسرة أخرى أصبحت تنعم بالدفء ليلاً.'],
        ];

        foreach ($updates as [$campaign, $author, $daysAgo, $titleEn, $titleAr, $bodyEn, $bodyAr]) {
            $postedAt = $today->subDays($daysAgo)->setTime(17, 0);
            (new CampaignUpdate([
                'campaign_id' => $campaigns[$campaign]->id,
                'user_id' => $team[$author]->id,
                'title' => ['en' => $titleEn, 'ar' => $titleAr],
                'body' => ['en' => $bodyEn, 'ar' => $bodyAr],
            ]))->forceFill(['created_at' => $postedAt, 'updated_at' => $postedAt])->save();
        }
    }

    private function invitation(User $owner, CarbonImmutable $today): void
    {
        Invitation::query()->create([
            'email' => 'volunteer@example.com',
            'role' => TenantRole::Admin->value,
            'invited_by' => $owner->id,
            'expires_at' => $today->addDays(4),
        ]);
    }

    /**
     * @param  array<string, Campaign>  $campaigns
     * @param  array{owner: User, admin: User, accountant: User}  $team
     */
    private function activity(array $campaigns, array $team, CarbonImmutable $today): void
    {
        $title = fn (string $key): array => ['title' => $campaigns[$key]->getTranslations('title')];
        $entries = [
            [92, 'owner', ActivityAction::BrandingUpdated, null, []],
            [90, 'owner', ActivityAction::CampaignCreated, 'ramadan', []],
            [90, 'owner', ActivityAction::CampaignPublished, 'ramadan', []],
            [90, 'owner', ActivityAction::CampaignCreated, 'water', []],
            [89, 'owner', ActivityAction::CampaignPublished, 'water', []],
            [80, 'admin', ActivityAction::MemberJoined, null, ['role' => TenantRole::Admin->value]],
            [78, 'accountant', ActivityAction::MemberJoined, null, ['role' => TenantRole::Accountant->value]],
            [75, 'admin', ActivityAction::CampaignCreated, 'winter', []],
            [75, 'owner', ActivityAction::CampaignPublished, 'winter', []],
            [45, 'admin', ActivityAction::CampaignCreated, 'school', []],
            [45, 'admin', ActivityAction::CampaignPublished, 'school', []],
            [40, 'admin', ActivityAction::CampaignUpdatePosted, 'water', []],
            [30, 'owner', ActivityAction::CampaignUpdatePosted, 'winter', []],
            [20, 'owner', ActivityAction::CampaignCompleted, 'ramadan', []],
            [15, 'owner', ActivityAction::CampaignUpdatePosted, 'ramadan', []],
            [10, 'admin', ActivityAction::SiteUpdated, null, []],
            [6, 'admin', ActivityAction::CampaignCreated, 'clinic', []],
            [5, 'admin', ActivityAction::CampaignUpdatePosted, 'winter', []],
            [3, 'owner', ActivityAction::MemberInvited, null, ['email' => 'volunteer@example.com', 'role' => TenantRole::Admin->value]],
            [2, 'accountant', ActivityAction::DonationsExported, null, ['from' => $today->startOfMonth()->toDateString(), 'to' => $today->toDateString()]],
        ];

        foreach ($entries as $index => [$daysAgo, $who, $action, $campaign, $properties]) {
            $subject = $campaign === null ? null : $campaigns[$campaign];
            (new Activity([
                'user_id' => $team[$who]->id,
                'action' => $action,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'properties' => $subject === null ? $properties : [...$properties, ...$title((string) $campaign)],
            ]))->forceFill(['created_at' => $today->subDays($daysAgo)->setTime(10, $index)])->save();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function site(): array
    {
        return [
            'headline' => ['en' => 'Neighbours helping neighbours, all year round', 'ar' => 'جيران يساعدون جيرانهم طوال العام'],
            'intro' => [
                'en' => 'Al-Noor Community Aid brings warmth, food, clean water and school supplies to families in need. Every gift is spent where you choose.',
                'ar' => 'جمعية النور للعون المجتمعي توصل الدفء والغذاء والمياه النظيفة واللوازم المدرسية إلى الأسر المحتاجة. كل تبرع يُصرف حيث تختار.',
            ],
            'about' => [
                'en' => "We started in 2014 as a group of volunteers handing out winter blankets. Today 120 volunteers run four programmes across the city and the villages around it.\n\nWe publish a report with receipts for every campaign, so you can see exactly what your gift paid for.",
                'ar' => "بدأنا عام 2014 مجموعةً من المتطوعين نوزّع بطانيات الشتاء. واليوم يدير 120 متطوعاً أربعة برامج في المدينة والقرى المحيطة بها.\n\nننشر تقريراً مع الإيصالات لكل حملة، لترى بالضبط ما الذي موّله تبرعك.",
            ],
            'address' => ['en' => '12 Olive Street, Old Town', 'ar' => '12 شارع الزيتون، البلدة القديمة'],
            'stats' => [
                ['value' => '12,000+', 'label' => ['en' => 'families helped', 'ar' => 'أسرة استفادت']],
                ['value' => '120', 'label' => ['en' => 'volunteers', 'ar' => 'متطوعاً']],
                ['value' => '11', 'label' => ['en' => 'years of service', 'ar' => 'عاماً من العطاء']],
            ],
            'phone' => '+1 555 0100',
            'email' => 'hello@example.com',
            'registration_number' => 'DEMO-2014-0142',
            'faq' => [
                [
                    'question' => ['en' => 'How much of my gift reaches the families?', 'ar' => 'كم يصل من تبرعي إلى الأسر؟'],
                    'answer' => ['en' => 'All of it goes to the campaign you choose. Our running costs are paid by a separate group of sponsors.', 'ar' => 'يذهب كله إلى الحملة التي تختارها. تكاليف التشغيل يغطيها داعمون آخرون بشكل منفصل.'],
                ],
                [
                    'question' => ['en' => 'Can I volunteer?', 'ar' => 'هل يمكنني التطوع؟'],
                    'answer' => ['en' => 'Yes. Write to us and we will invite you to the next packing day.', 'ar' => 'نعم. راسلنا وسندعوك إلى يوم التجهيز القادم.'],
                ],
            ],
        ];
    }
}
