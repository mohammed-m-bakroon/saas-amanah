@php
    use App\Support\Money;
    use Illuminate\Support\Number;

    $locale = app()->getLocale();
    $canManageCampaigns = auth()->user()->can('manageCampaigns', $tenant);
    $canManageTeam = auth()->user()->can('manageTeam', $tenant);

    $stats = [
        [
            'label' => __('Published campaigns'), 'value' => $publishedCount, 'icon' => 'megaphone',
            'note' => $endingSoonCount > 0
                ? trans_choice(':count ends this week|:count end this week', $endingSoonCount)
                : __('None end this week'),
        ],
        [
            'label' => __('Drafts'), 'value' => $draftCount, 'icon' => 'pencil',
            'note' => __('Only your team can see drafts'),
        ],
        [
            'label' => __('Team members'), 'value' => $memberCount, 'icon' => 'users',
            'note' => $canManageTeam
                ? trans_choice(':count invitation pending|:count invitations pending', $pendingInvitationCount)
                : __('People who run this charity'),
        ],
    ];
    // FR-22: donation numbers (UTC month), from the daily summaries.
    $currency = $donationStats->currency;
    $other = collect($donationStats->otherCurrencies)->map(fn (int $amount, string $code): string => Money::format($amount, $code))->implode(' · ');
    $donationCards = [
        [
            'label' => __('Raised this month'), 'value' => Money::format($donationStats->raisedThisMonth, $currency), 'icon' => 'banknotes',
            'note' => __('Last month: :amount', ['amount' => Money::format($donationStats->raisedLastMonth, $currency)])
                .($other !== '' ? ' · '.__('also :amounts', ['amounts' => $other]) : ''),
        ],
        [
            'label' => __('Donors'), 'value' => Number::format($donationStats->donorCount, locale: $locale), 'icon' => 'heart',
            'note' => trans_choice(':count new this month|:count new this month', $donationStats->newDonorsThisMonth),
        ],
        [
            'label' => __('Active monthly gifts'), 'value' => Number::format($donationStats->activeMonthlyGifts, locale: $locale), 'icon' => 'arrow-path',
            'note' => __(':amount every month', ['amount' => Money::format($donationStats->monthlyIncome, $currency)]),
        ],
    ];
    $card = 'rounded-2xl bg-card ring-1 ring-foreground/5';
    $sectionLink = 'inline-flex min-h-11 items-center text-sm font-medium text-primary underline underline-offset-2 hover:text-primary-hover';
@endphp
<x-layouts.dashboard :title="__('Overview')">
    @if (session('status'))
        <p class="mb-6 rounded-xl border border-success/20 bg-success-bg p-3 text-sm text-success" role="status">{{ session('status') }}</p>
    @endif

    <div>
        <h1 class="text-xl font-bold text-foreground sm:text-2xl">{{ __('Overview') }}</h1>
        <p class="mt-1 text-sm text-muted-foreground">{{ __('Welcome back, :name.', ['name' => auth()->user()->name]) }}</p>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <dl class="grid gap-4 sm:grid-cols-3" aria-label="{{ __('Donations') }}">
                @foreach ($donationCards as $stat)
                    <div class="{{ $card }} flex flex-col">
                        <div class="flex items-start justify-between gap-3 p-4">
                            <div class="min-w-0">
                                <dt class="text-sm text-muted-foreground">{{ $stat['label'] }}</dt>
                                <dd class="mt-1 truncate text-2xl font-bold text-foreground">{{ $stat['value'] }}</dd>
                            </div>
                            <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary-hover">
                                <x-icon :name="$stat['icon']" />
                            </span>
                        </div>
                        <dd class="mt-auto border-t border-border px-4 py-2.5 text-xs text-muted-foreground">{{ $stat['note'] }}</dd>
                    </div>
                @endforeach
            </dl>

            <dl class="grid gap-4 sm:grid-cols-3">
                @foreach ($stats as $stat)
                    <div class="{{ $card }} flex flex-col">
                        <div class="flex items-start justify-between gap-3 p-4">
                            <div>
                                <dt class="text-sm text-muted-foreground">{{ $stat['label'] }}</dt>
                                <dd class="mt-1 text-3xl font-bold text-foreground">{{ Number::format($stat['value'], locale: $locale) }}</dd>
                            </div>
                            <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary-hover">
                                <x-icon :name="$stat['icon']" />
                            </span>
                        </div>
                        <dd class="mt-auto border-t border-border px-4 py-2.5 text-xs text-muted-foreground">{{ $stat['note'] }}</dd>
                    </div>
                @endforeach
            </dl>

            <section class="{{ $card }}" aria-labelledby="recent-heading">
                <div class="flex items-center justify-between gap-4 border-b border-border px-5 py-3">
                    <h2 id="recent-heading" class="font-semibold text-foreground">{{ __('Recent campaigns') }}</h2>
                    <a href="{{ route('tenant.campaigns') }}" class="{{ $sectionLink }}">{{ __('All campaigns') }}</a>
                </div>

                @if ($recentCampaigns->isEmpty())
                    <div class="px-5 py-12 text-center">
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
                                    <img src="{{ $campaign->imageUrl() }}" alt="" width="96" height="64" loading="lazy" class="hidden h-16 w-24 shrink-0 rounded-lg bg-muted object-cover sm:block">
                                @endif
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <p class="min-w-0 truncate font-medium text-foreground">{{ $campaign->title }}</p>
                                        <x-campaign-status :status="$campaign->status" />
                                    </div>
                                    <div class="mt-2 flex items-center gap-3">
                                        <x-progress-bar :value="$campaign->progressPercent()" :label="__('Donations raised')" />
                                        <span class="shrink-0 text-sm text-muted-foreground">{{ Number::percentage($campaign->progressPercent(), locale: $locale) }}</span>
                                    </div>
                                    <p class="mt-1 text-sm text-muted-foreground">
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
            </section>
        </div>

        <div class="space-y-6">
            <section class="{{ $card }} p-4" aria-labelledby="attention-heading">
                <h2 id="attention-heading" class="px-1 font-semibold text-foreground">{{ __('Needs attention') }}</h2>

                @if ($alerts === [])
                    <div class="mt-3 flex items-center gap-3 rounded-xl bg-canvas/70 p-4">
                        <x-icon name="check-circle" class="size-6 text-success" />
                        <p class="text-sm text-foreground">{{ __('All clear. Nothing needs your attention right now.') }}</p>
                    </div>
                @else
                    <ul class="mt-3 space-y-3">
                        @foreach ($alerts as $alert)
                            @php($warning = $alert['tone'] === 'warning')
                            <li class="rounded-xl bg-canvas/70 p-4">
                                <div class="flex gap-3">
                                    <span @class([
                                        'flex size-8 shrink-0 items-center justify-center rounded-full',
                                        'bg-warning-bg text-warning' => $warning,
                                        'bg-primary/10 text-primary-hover' => ! $warning,
                                    ])>
                                        <x-icon :name="$warning ? 'warning' : 'clock'" class="size-4" />
                                    </span>
                                    <div class="min-w-0">
                                        <p class="font-medium leading-snug text-foreground">{{ $alert['title'] }}</p>
                                        <p class="mt-1 text-sm text-muted-foreground">{{ $alert['body'] }}</p>
                                        <a href="{{ $alert['url'] }}" class="{{ $sectionLink }}">{{ $alert['action'] }}</a>
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            @if ($recentActivity !== null)
                <section class="{{ $card }}" aria-labelledby="activity-heading">
                    <div class="flex items-center justify-between gap-4 border-b border-border px-5 py-3">
                        <h2 id="activity-heading" class="font-semibold text-foreground">{{ __('Recent activity') }}</h2>
                        <a href="{{ route('tenant.activity') }}" class="{{ $sectionLink }}">{{ __('See all') }}</a>
                    </div>
                    @if ($recentActivity->isEmpty())
                        <p class="px-5 py-6 text-sm text-muted-foreground">{{ __('Changes to campaigns, the team and your site will appear here.') }}</p>
                    @else
                        <x-activity-list :activities="$recentActivity" />
                    @endif
                </section>
            @endif

            <section class="{{ $card }} p-5" aria-labelledby="site-heading">
                <h2 id="site-heading" class="font-semibold text-foreground">{{ __('Your public site') }}</h2>
                <p class="mt-1 text-sm text-muted-foreground">{{ __('Donors see your published campaigns here.') }}</p>
                <a href="{{ $tenant->url() }}" dir="ltr" class="mt-3 block truncate font-medium text-primary underline underline-offset-2 hover:text-primary-hover">{{ $tenant->subdomain }}.{{ config('tenancy.central_domain') }}</a>

                <dl class="mt-5 space-y-3 border-t border-border pt-4 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted-foreground">{{ __('Currency') }}</dt>
                        <dd class="font-medium text-foreground" dir="ltr">{{ $tenant->currency() }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted-foreground">{{ __('Default language') }}</dt>
                        <dd class="font-medium text-foreground">{{ \App\Support\Locale::supported()[$tenant->locale()] ?? $tenant->locale() }}</dd>
                    </div>
                </dl>

                @can('updateSettings', $tenant)
                    <a href="{{ route('tenant.site') }}" class="{{ $sectionLink }} mt-2">{{ __('Edit site') }}</a>
                @endcan
            </section>
        </div>
    </div>
</x-layouts.dashboard>
