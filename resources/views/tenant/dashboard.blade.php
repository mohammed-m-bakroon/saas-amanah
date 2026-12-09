@php
    use App\Support\Money;
    use Illuminate\Support\Number;

    /*
     * Overview (dashboard v4): numbers, a 30-day chart, what needs attention, latest donations,
     * quick actions, recent activity, campaign progress and the charity's key facts. One page, simple.
     */
    $locale = app()->getLocale();
    $user = auth()->user();
    $canManageCampaigns = $user->can('manageCampaigns', $tenant);
    $canManageTeam = $user->can('manageTeam', $tenant);
    $currency = $donationStats->currency;
    $sectionLink = 'inline-flex min-h-11 items-center gap-1 text-sm font-medium text-primary-ink transition-colors duration-150 hover:text-primary-ink-hover';

    // FR-22: donation numbers (UTC month), from the daily summaries.
    $other = collect($donationStats->otherCurrencies)->map(fn (int $amount, string $code): string => Money::format($amount, $code))->implode(' · ');
    // Each card has a mini chart: money per day, new donors per day, new monthly gifts per day, campaign progress.
    $stats = [
        [
            'label' => __('Raised this month'), 'value' => Money::format($donationStats->raisedThisMonth, $currency), 'icon' => 'banknotes',
            'note' => __('Last month: :amount', ['amount' => Money::format($donationStats->raisedLastMonth, $currency)])
                .($other !== '' ? ' · '.__('also :amounts', ['amounts' => $other]) : ''),
            'chart' => ['type' => 'area', 'values' => array_column($dailyDonations, 'amount'), 'max' => null, 'label' => __('Money raised per day, last 30 days')],
        ],
        [
            'label' => __('Donors'), 'value' => Number::format($donationStats->donorCount, locale: $locale), 'icon' => 'heart',
            'note' => trans_choice(':count new this month|:count new this month', $donationStats->newDonorsThisMonth),
            'chart' => ['type' => 'bars', 'values' => $newDonorsDaily, 'max' => null, 'label' => __('New donors per day, last 30 days')],
        ],
        [
            'label' => __('Active monthly gifts'), 'value' => Number::format($donationStats->activeMonthlyGifts, locale: $locale), 'icon' => 'arrow-path',
            'note' => __(':amount every month', ['amount' => Money::format($donationStats->monthlyIncome, $currency)]),
            'chart' => ['type' => 'area', 'values' => $newMonthlyGiftsDaily, 'max' => null, 'label' => __('New monthly gifts per day, last 30 days')],
        ],
        [
            'label' => __('Published campaigns'), 'value' => Number::format($publishedCount, locale: $locale), 'icon' => 'megaphone',
            'note' => $endingSoonCount > 0
                ? trans_choice(':count ends this week|:count end this week', $endingSoonCount)
                : __('None end this week'),
            'chart' => ['type' => 'bars', 'values' => $publishedProgress, 'max' => 100, 'label' => __('How far each published campaign is toward its goal')],
        ],
    ];

    // Chart: one bar per day, scaled to the best day.
    $chartTotal = array_sum(array_column($dailyDonations, 'amount'));
    $chartGifts = array_sum(array_column($dailyDonations, 'gifts'));
    $chartMax = max(1, ...array_column($dailyDonations, 'amount'));
    $barWidth = 8;
    $barGap = 2;
    $chartHeight = 120;
    $chartWidth = count($dailyDonations) * ($barWidth + $barGap) - $barGap;

    $quickActions = array_values(array_filter([
        ['show' => $canManageCampaigns, 'url' => route('tenant.campaigns.create'), 'icon' => 'plus', 'label' => __('New campaign')],
        ['show' => $canManageTeam, 'url' => route('tenant.team'), 'icon' => 'user-plus', 'label' => __('Invite a member')],
        ['show' => $user->can('updateSettings', $tenant), 'url' => route('tenant.site'), 'icon' => 'globe', 'label' => __('Edit site')],
        ['show' => $user->can('viewDonors', $tenant), 'url' => route('tenant.donors'), 'icon' => 'arrow-down-tray', 'label' => __('Export donations')],
        ['show' => true, 'url' => $tenant->url(), 'icon' => 'external', 'label' => __('View public site')],
    ], fn (array $action): bool => $action['show']));
@endphp
<x-layouts.dashboard :title="__('Overview')">
    @if (session('status'))
        <p class="mb-6 flex items-center gap-2 rounded-xl border border-success/20 bg-success-bg p-3 text-sm font-medium text-success" role="status">
            <x-icon name="check-circle" class="size-5" />{{ session('status') }}
        </p>
    @endif

    <x-page-header :title="__('Overview')" :description="__('Welcome back, :name.', ['name' => $user->name])">
        @if ($canManageCampaigns)
            <x-slot:actions>
                <a href="{{ route('tenant.campaigns.create') }}" class="inline-flex min-h-11 items-center gap-2 rounded-full bg-primary px-4 text-sm font-semibold text-on-primary transition-colors duration-150 hover:bg-primary-hover">
                    <x-icon name="plus" class="size-5" />{{ __('New campaign') }}
                </a>
            </x-slot:actions>
        @endif
    </x-page-header>

    {{-- Numbers --}}
    <dl class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($stats as $stat)
            <x-stat-card :label="$stat['label']" :value="$stat['value']" :icon="$stat['icon']" :note="$stat['note']">
                <x-sparkline :type="$stat['chart']['type']" :values="$stat['chart']['values']" :max="$stat['chart']['max']" :label="$stat['chart']['label']" />
            </x-stat-card>
        @endforeach
    </dl>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        {{-- Chart --}}
        <x-card :heading="__('Donations, last 30 days')" :description="__(':amount from :count gifts', ['amount' => Money::format($chartTotal, $currency), 'count' => Number::format($chartGifts, locale: $locale)])" class="lg:col-span-2">
            @if ($chartTotal === 0)
                <div class="flex h-40 flex-col items-center justify-center text-center">
                    <x-icon name="banknotes" class="size-8 text-muted-foreground" />
                    <p class="mt-2 text-sm text-muted-foreground">{{ __('No donations in the last 30 days yet.') }}</p>
                </div>
            @else
                <svg viewBox="0 0 {{ $chartWidth }} {{ $chartHeight }}" preserveAspectRatio="none" class="h-40 w-full text-primary-ink rtl:-scale-x-100"
                    role="img" aria-label="{{ __('Donations per day over the last 30 days, :amount in total.', ['amount' => Money::format($chartTotal, $currency)]) }}">
                    @foreach ($dailyDonations as $index => $day)
                        @php($barHeight = $day['amount'] > 0 ? max(3, round($day['amount'] / $chartMax * ($chartHeight - 4))) : 2)
                        <rect x="{{ $index * ($barWidth + $barGap) }}" y="{{ $chartHeight - $barHeight }}" width="{{ $barWidth }}" height="{{ $barHeight }}" rx="1.5"
                            @class(['fill-current' => $day['amount'] > 0, 'fill-border' => $day['amount'] === 0])>
                            <title>{{ $day['date']->translatedFormat('j M') }}: {{ Money::format($day['amount'], $currency) }}</title>
                        </rect>
                    @endforeach
                </svg>
                <div class="mt-2 flex justify-between text-xs text-muted-foreground">
                    <span>{{ $dailyDonations[0]['date']->translatedFormat('j M') }}</span>
                    <span>{{ __('Today') }}</span>
                </div>
            @endif
        </x-card>

        {{-- Needs attention --}}
        <x-card :heading="__('Needs attention')" :padded="false">
            @if ($alerts === [])
                <div class="flex items-center gap-3 p-5">
                    <x-icon name="check-circle" class="size-6 shrink-0 text-success" />
                    <p class="text-sm text-foreground">{{ __('All clear. Nothing needs your attention right now.') }}</p>
                </div>
            @else
                <ul class="divide-y divide-border">
                    @foreach ($alerts as $alert)
                        @php($warning = $alert['tone'] === 'warning')
                        <li class="flex gap-3 px-5 py-4">
                            <span @class([
                                'flex size-8 shrink-0 items-center justify-center rounded-full',
                                'bg-warning-bg text-warning' => $warning,
                                'bg-primary/10 text-primary-ink' => ! $warning,
                            ])>
                                <x-icon :name="$warning ? 'warning' : 'clock'" class="size-4" />
                            </span>
                            <div class="min-w-0">
                                <p class="text-sm font-medium leading-snug text-foreground">{{ $alert['title'] }}</p>
                                <p class="mt-0.5 text-sm text-muted-foreground">{{ $alert['body'] }}</p>
                                <a href="{{ $alert['url'] }}" class="{{ $sectionLink }}">{{ $alert['action'] }}</a>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>

        {{-- Latest donations --}}
        <x-card :heading="__('Latest donations')" :padded="false" class="lg:col-span-2">
            <x-slot:actions>
                @can('viewDonors', $tenant)
                    <a href="{{ route('tenant.donors') }}" class="{{ $sectionLink }}">{{ __('All donors') }}</a>
                @endcan
            </x-slot:actions>
            @if ($latestDonations->isEmpty())
                <p class="px-5 py-8 text-center text-sm text-muted-foreground">{{ __('Donations appear here as soon as someone gives.') }}</p>
            @else
                <ul class="divide-y divide-border">
                    @foreach ($latestDonations as $donation)
                        <li class="flex items-center gap-3 px-5 py-3">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-success-bg text-success"><x-icon name="heart" class="size-4" /></span>
                            <div class="min-w-0 flex-1">
                                <p class="flex flex-wrap items-center gap-2 text-sm font-medium text-foreground">
                                    {{ $donation->donor_name ?? __('Name not given') }}
                                    @if ($donation->is_anonymous)
                                        <x-badge color="gray">{{ __('Anonymous in public') }}</x-badge>
                                    @endif
                                </p>
                                <p class="truncate text-xs text-muted-foreground">
                                    {{ $donation->campaign?->title ?? '—' }} · <time datetime="{{ $donation->paid_at->toIso8601String() }}">{{ $donation->paid_at->diffForHumans() }}</time>
                                </p>
                            </div>
                            <p class="shrink-0 text-sm font-semibold text-foreground">{{ Money::format($donation->amount, $donation->currency) }}</p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>

        {{-- Quick actions --}}
        <x-card :heading="__('Quick actions')" :padded="false">
            <ul class="divide-y divide-border">
                @foreach ($quickActions as $action)
                    <li>
                        <a href="{{ $action['url'] }}" class="flex min-h-12 items-center gap-3 px-5 text-sm font-medium text-foreground transition-colors duration-150 hover:bg-muted">
                            <span class="flex size-8 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary-ink"><x-icon :name="$action['icon']" class="size-4" /></span>
                            <span class="flex-1">{{ $action['label'] }}</span>
                            <x-icon name="chevron-down" class="size-4 -rotate-90 text-muted-foreground rtl:rotate-90" />
                        </a>
                    </li>
                @endforeach
            </ul>
        </x-card>

        {{-- Campaigns --}}
        <x-card :heading="__('Recent campaigns')" :padded="false" class="lg:col-span-2">
            <x-slot:actions>
                <a href="{{ route('tenant.campaigns') }}" class="{{ $sectionLink }}">{{ __('All campaigns') }}</a>
            </x-slot:actions>
            @if ($recentCampaigns->isEmpty())
                <div class="px-5 py-10 text-center">
                    <p class="font-medium text-foreground">{{ __('No campaigns yet') }}</p>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ $canManageCampaigns ? __('Create your first campaign to start collecting donations.') : __('Your charity has not created any campaigns yet.') }}
                    </p>
                </div>
            @else
                <ul class="divide-y divide-border">
                    @foreach ($recentCampaigns as $campaign)
                        <li class="flex gap-4 px-5 py-4">
                            @if ($campaign->imageUrl())
                                <img src="{{ $campaign->imageUrl() }}" alt="" width="80" height="56" loading="lazy" class="hidden h-14 w-20 shrink-0 rounded-xl bg-muted object-cover sm:block">
                            @endif
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <p class="min-w-0 truncate text-sm font-medium text-foreground">{{ $campaign->title }}</p>
                                    <x-campaign-status :status="$campaign->status" />
                                </div>
                                <div class="mt-2 flex items-center gap-3">
                                    <x-progress-bar :value="$campaign->progressPercent()" :label="__('Donations raised')" />
                                    <span class="w-10 shrink-0 text-end text-xs text-muted-foreground">{{ Number::percentage($campaign->progressPercent(), locale: $locale) }}</span>
                                </div>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{ __(':raised raised of :goal', [
                                        'raised' => Money::format($campaign->raised_amount, $campaign->currency),
                                        'goal' => Money::format($campaign->goal_amount, $campaign->currency),
                                    ]) }}
                                </p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>

        <div class="space-y-6">
            {{-- Recent activity (FR-23), Owners and Admins --}}
            @if ($recentActivity !== null)
                <x-card :heading="__('Recent activity')" :padded="false">
                    <x-slot:actions>
                        <a href="{{ route('tenant.activity') }}" class="{{ $sectionLink }}">{{ __('See all') }}</a>
                    </x-slot:actions>
                    @if ($recentActivity->isEmpty())
                        <p class="px-5 py-6 text-sm text-muted-foreground">{{ __('Changes to campaigns, the team and your site will appear here.') }}</p>
                    @else
                        <x-activity-list :activities="$recentActivity" />
                    @endif
                </x-card>
            @endif

            {{-- The charity at a glance --}}
            <x-card :heading="__('Your charity')">
                <a href="{{ $tenant->url() }}" dir="ltr" class="block truncate text-sm font-medium text-primary-ink underline underline-offset-2 hover:text-primary-ink-hover">{{ $tenant->subdomain }}.{{ config('tenancy.central_domain') }}</a>
                <dl class="mt-4 divide-y divide-border text-sm">
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-muted-foreground">{{ __('Drafts') }}</dt>
                        <dd class="font-medium text-foreground">{{ Number::format($draftCount, locale: $locale) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-muted-foreground">{{ __('Team members') }}</dt>
                        <dd class="font-medium text-foreground">{{ Number::format($memberCount, locale: $locale) }}</dd>
                    </div>
                    @if ($canManageTeam && $pendingInvitationCount > 0)
                        <div class="flex justify-between gap-4 py-2">
                            <dt class="text-muted-foreground">{{ __('Invitations') }}</dt>
                            <dd class="font-medium text-foreground">{{ trans_choice(':count invitation pending|:count invitations pending', $pendingInvitationCount) }}</dd>
                        </div>
                    @endif
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-muted-foreground">{{ __('Currency') }}</dt>
                        <dd class="font-medium text-foreground" dir="ltr">{{ $tenant->currency() }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-muted-foreground">{{ __('Default language') }}</dt>
                        <dd class="font-medium text-foreground">{{ \App\Support\Locale::supported()[$tenant->locale()] ?? $tenant->locale() }}</dd>
                    </div>
                </dl>
            </x-card>
        </div>
    </div>
</x-layouts.dashboard>
