@php
    use App\Domain\Tenancy\Enums\TenantStatus;
    use App\Support\Money;
    use Illuminate\Support\Number;

    /** @var \App\Domain\Platform\PlatformMetrics $metrics */
    $locale = app()->getLocale();
    $sectionLink = 'inline-flex min-h-11 items-center gap-1 text-sm font-medium text-primary transition-colors duration-150 hover:text-primary-hover';
    $readOnly = $metrics->charitiesByStatus[TenantStatus::ReadOnly->value] ?? 0;
    $suspended = $metrics->charitiesByStatus[TenantStatus::Suspended->value] ?? 0;

    $cards = [
        [
            'label' => __('Monthly recurring revenue'), 'icon' => 'banknotes',
            'value' => Money::format($metrics->mrr, $metrics->currency),
            'note' => trans_choice(':count paying charity|:count paying charities', $metrics->paying)
                .($metrics->mrrEstimated ? ' · '.__('estimated: Stripe could not be reached') : ''),
        ],
        [
            'label' => __('Charities'), 'icon' => 'building',
            'value' => Number::format($metrics->charityCount, locale: $locale),
            'note' => trans_choice(':count new in the last 30 days|:count new in the last 30 days', $metrics->newCharities),
        ],
        [
            'label' => __('On free trial'), 'icon' => 'clock',
            'value' => Number::format($metrics->onTrial, locale: $locale),
            'note' => __('No subscription yet'),
        ],
        [
            'label' => __('Payments missing'), 'icon' => 'warning',
            'value' => Number::format($metrics->pastDue->count(), locale: $locale),
            'note' => __(':readonly read-only · :suspended suspended', [
                'readonly' => Number::format($readOnly, locale: $locale),
                'suspended' => Number::format($suspended, locale: $locale),
            ]),
        ],
    ];

    // New charities per day.
    $signupTotal = array_sum(array_column($signups, 'count'));
    $signupMax = max(1, ...array_column($signups, 'count'));
    $barWidth = 8;
    $barGap = 2;
    $chartHeight = 120;
    $chartWidth = count($signups) * ($barWidth + $barGap) - $barGap;
@endphp
<x-layouts.admin :title="__('Overview')">
    <x-page-header :title="__('Platform overview')" :description="__('Every charity on Amanah at a glance.')">
        <x-slot:actions>
            <a href="{{ route('admin.charities') }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-on-primary transition-colors duration-150 hover:bg-primary-hover">
                <x-icon name="building" class="size-5" />{{ __('All charities') }}
            </a>
        </x-slot:actions>
    </x-page-header>

    <dl class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($cards as $stat)
            <div class="flex flex-col rounded-xl border border-border bg-card shadow-sm">
                <div class="flex items-start justify-between gap-3 p-5">
                    <div class="min-w-0">
                        <dt class="text-sm font-medium text-muted-foreground">{{ $stat['label'] }}</dt>
                        <dd class="mt-2 truncate text-2xl font-semibold text-foreground">{{ $stat['value'] }}</dd>
                    </div>
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary-hover"><x-icon :name="$stat['icon']" class="size-5" /></span>
                </div>
                <dd class="mt-auto border-t border-border px-5 py-3 text-xs text-muted-foreground">{{ $stat['note'] }}</dd>
            </div>
        @endforeach
    </dl>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        {{-- Trials ending soon: reach the charity before it becomes read-only. --}}
        <x-card :heading="__('Trials ending soon')" :description="__('Free trials that end in the next :days days, soonest first.', ['days' => \App\Domain\Platform\PlatformMetrics::TRIAL_ENDING_DAYS])" :padded="false" class="lg:col-span-2">
            @if ($trialsEnding->isEmpty())
                <div class="flex items-center gap-3 p-5">
                    <x-icon name="check-circle" class="size-6 shrink-0 text-success" />
                    <p class="text-sm text-foreground">{{ __('No free trial ends in the next :days days.', ['days' => \App\Domain\Platform\PlatformMetrics::TRIAL_ENDING_DAYS]) }}</p>
                </div>
            @else
                <ul class="divide-y divide-border">
                    @foreach ($trialsEnding as $charity)
                        @php
                            $owner = $charity->owners()->first();
                        @endphp
                        <li class="flex flex-wrap items-center gap-3 px-5 py-3">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-warning-bg text-warning"><x-icon name="clock" class="size-4" /></span>
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('admin.charities.show', $charity) }}" class="block truncate text-sm font-medium text-foreground hover:underline">{{ $charity->name }}</a>
                                @if ($owner)
                                    <a href="mailto:{{ $owner->email }}" class="block truncate text-xs text-muted-foreground hover:text-foreground" dir="ltr">{{ $owner->email }}</a>
                                @endif
                            </div>
                            <p class="shrink-0 text-end text-sm">
                                <span class="font-medium text-foreground">{{ $charity->trial_ends_at?->diffForHumans() }}</span>
                                <span class="block text-xs text-muted-foreground">{{ $charity->trial_ends_at?->translatedFormat('j M Y') }}</span>
                            </p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>

        {{-- System health summary --}}
        @php
            [$healthTone, $healthIcon, $healthText] = match ($health) {
                \App\Domain\Platform\SystemHealth::PROBLEM => ['bg-destructive/10 text-destructive', 'warning', trans_choice(':count check needs attention|:count checks need attention', $healthIssues)],
                \App\Domain\Platform\SystemHealth::WARNING => ['bg-warning-bg text-warning', 'clock', trans_choice(':count check needs attention|:count checks need attention', $healthIssues)],
                default => ['bg-success-bg text-success', 'check-circle', __('Everything is working.')],
            };
        @endphp
        <x-card :heading="__('System health')">
            <x-slot:actions>
                <x-health-status :status="$health" />
            </x-slot:actions>
            <div class="flex items-center gap-3">
                <span class="flex size-11 shrink-0 items-center justify-center rounded-full {{ $healthTone }}"><x-icon :name="$healthIcon" /></span>
                <p class="text-sm font-medium text-foreground">{{ $healthText }}</p>
            </div>
            <p class="mt-3 text-sm text-muted-foreground">{{ __('Background jobs, Stripe donation events and the daily tasks.') }}</p>
            <a href="{{ route('admin.health') }}" class="{{ $sectionLink }}">{{ __('See details') }}</a>
        </x-card>

        <x-card :heading="__('New charities, last 30 days')" :description="trans_choice(':count new charity|:count new charities', $signupTotal)" class="lg:col-span-2">
            @if ($signupTotal === 0)
                <div class="flex h-40 flex-col items-center justify-center text-center">
                    <x-icon name="building" class="size-8 text-muted-foreground" />
                    <p class="mt-2 text-sm text-muted-foreground">{{ __('No new charities in the last 30 days.') }}</p>
                </div>
            @else
                <svg viewBox="0 0 {{ $chartWidth }} {{ $chartHeight }}" preserveAspectRatio="none" class="h-40 w-full text-primary rtl:-scale-x-100"
                    role="img" aria-label="{{ __('New charities per day over the last 30 days, :count in total.', ['count' => $signupTotal]) }}">
                    @foreach ($signups as $index => $day)
                        @php
                            $barHeight = $day['count'] > 0 ? max(4, round($day['count'] / $signupMax * ($chartHeight - 4))) : 2;
                        @endphp
                        <rect x="{{ $index * ($barWidth + $barGap) }}" y="{{ $chartHeight - $barHeight }}" width="{{ $barWidth }}" height="{{ $barHeight }}" rx="1.5"
                            @class(['fill-current' => $day['count'] > 0, 'fill-border' => $day['count'] === 0])>
                            <title>{{ $day['date']->translatedFormat('j M') }}: {{ $day['count'] }}</title>
                        </rect>
                    @endforeach
                </svg>
                <div class="mt-2 flex justify-between text-xs text-muted-foreground">
                    <span>{{ $signups[0]['date']->translatedFormat('j M') }}</span>
                    <span>{{ __('Today') }}</span>
                </div>
            @endif
        </x-card>

        <x-card :heading="__('Donations, last 30 days')" :description="__('Paid straight to the charities’ own Stripe accounts.')">
            @if ($metrics->donations === [])
                <div class="flex h-32 flex-col items-center justify-center text-center">
                    <x-icon name="heart" class="size-8 text-muted-foreground" />
                    <p class="mt-2 text-sm text-muted-foreground">{{ __('No donations yet.') }}</p>
                </div>
            @else
                <dl class="space-y-3">
                    @foreach ($metrics->donations as $currency => $total)
                        <div class="flex items-center justify-between gap-4 rounded-lg bg-muted/60 px-4 py-3">
                            <dt class="text-sm font-medium text-muted-foreground" dir="ltr">{{ $currency }}</dt>
                            <dd class="text-lg font-semibold text-foreground">{{ Money::format($total, $currency) }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif
        </x-card>

        {{-- Trial → paid: overall rate and per month of sign-up. --}}
        @php
            $conversionMax = max(1, ...array_column($conversion['months'], 'signups'));
        @endphp
        <x-card :heading="__('Trial → paid')" :description="__('Verified charities that started a paid plan.')" class="lg:col-span-2">
            <div class="flex flex-wrap items-end gap-x-8 gap-y-6">
                <div>
                    <p class="text-4xl font-semibold tracking-tight text-foreground">
                        {{ $conversion['rate'] === null ? '—' : \Illuminate\Support\Number::percentage($conversion['rate'] * 100, maxPrecision: 1, locale: $locale) }}
                    </p>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ __(':paid of :total charities started paying', [
                            'paid' => \Illuminate\Support\Number::format($conversion['paid'], locale: $locale),
                            'total' => \Illuminate\Support\Number::format($conversion['total'], locale: $locale),
                        ]) }}
                    </p>
                </div>

                <div class="min-w-0 flex-1">
                    <ul class="flex h-32 items-end gap-3" aria-label="{{ __('Sign-ups and paying charities per month') }}">
                        @foreach ($conversion['months'] as $month)
                            <li class="flex h-full flex-1 flex-col items-center justify-end gap-1">
                                <div class="relative flex w-full max-w-10 flex-1 items-end overflow-hidden rounded-md bg-muted" title="{{ __(':month: :signups signed up, :paid started paying', ['month' => $month['month']->translatedFormat('F Y'), 'signups' => $month['signups'], 'paid' => $month['paid']]) }}">
                                    <span class="absolute inset-x-0 bottom-0 bg-primary/25" style="height: {{ round($month['signups'] / $conversionMax * 100) }}%"></span>
                                    <span class="absolute inset-x-0 bottom-0 bg-primary" style="height: {{ round($month['paid'] / $conversionMax * 100) }}%"></span>
                                </div>
                                <span class="text-xs text-muted-foreground">{{ $month['month']->translatedFormat('M') }}</span>
                                <span class="sr-only">{{ __(':month: :signups signed up, :paid started paying', ['month' => $month['month']->translatedFormat('F Y'), 'signups' => $month['signups'], 'paid' => $month['paid']]) }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground" aria-hidden="true">
                        <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-primary/25"></span>{{ __('Signed up') }}</span>
                        <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-primary"></span>{{ __('Started paying') }}</span>
                    </p>
                </div>
            </div>
        </x-card>

        {{-- Registered but never verified (FR-02). --}}
        <x-card :heading="__('Waiting for verification')" :description="trans_choice(':count charity never verified its email|:count charities never verified their email', $unverifiedCount)" :padded="false">
            @if ($unverified->isEmpty())
                <div class="flex items-center gap-3 p-5">
                    <x-icon name="check-circle" class="size-6 shrink-0 text-success" />
                    <p class="text-sm text-foreground">{{ __('Every charity has verified its email.') }}</p>
                </div>
            @else
                <ul class="divide-y divide-border">
                    @foreach ($unverified as $charity)
                        <li>
                            <a href="{{ route('admin.charities.show', $charity) }}" class="flex items-center gap-3 px-5 py-3 transition-colors duration-150 hover:bg-muted/50">
                                <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground"><x-icon name="mail" class="size-4" /></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-medium text-foreground">{{ $charity->name }}</span>
                                    <span class="block text-xs text-muted-foreground">{{ __('Registered :when', ['when' => $charity->created_at?->diffForHumans()]) }}</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
                @if ($unverifiedCount > $unverified->count())
                    <div class="border-t border-border px-5 py-2">
                        <a href="{{ route('admin.charities', ['status' => \App\Domain\Tenancy\Enums\TenantStatus::Pending->value]) }}" class="{{ $sectionLink }}">{{ __('See all') }}</a>
                    </div>
                @endif
            @endif
        </x-card>

        <x-card :heading="__('Past-due subscriptions')" :description="__('A charity becomes read-only :days days after its payment first failed.', ['days' => config('billing.grace_days')])" :padded="false" class="lg:col-span-2">
            @if ($metrics->pastDue->isEmpty())
                <div class="flex items-center gap-3 p-5">
                    <x-icon name="check-circle" class="size-6 shrink-0 text-success" />
                    <p class="text-sm text-foreground">{{ __('Every subscription is paid.') }}</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-start text-sm">
                        <thead class="bg-muted/60 text-xs text-muted-foreground">
                            <tr>
                                <th scope="col" class="px-5 py-3 text-start font-medium">{{ __('Charity') }}</th>
                                <th scope="col" class="px-5 py-3 text-start font-medium">{{ __('Plan') }}</th>
                                <th scope="col" class="px-5 py-3 text-start font-medium">{{ __('Missing since') }}</th>
                                <th scope="col" class="px-5 py-3 text-start font-medium">{{ __('Access') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @foreach ($metrics->pastDue as $row)
                                <tr class="transition-colors duration-75 hover:bg-muted/40">
                                    <td class="px-5 py-3">
                                        <a href="{{ route('admin.charities.show', $row['tenant']) }}" class="font-medium text-foreground underline-offset-2 hover:underline">{{ $row['tenant']->name }}</a>
                                        <p class="text-xs text-muted-foreground" dir="ltr">{{ $row['tenant']->subdomain }}</p>
                                    </td>
                                    <td class="px-5 py-3">{{ $row['plan']?->name() ?? '—' }}</td>
                                    <td class="px-5 py-3">
                                        {{ $row['since']?->translatedFormat('j M Y') ?? '—' }}
                                        @if ($row['graceEndsAt']?->isFuture())
                                            <p class="text-xs text-muted-foreground">{{ __('Read-only on :date', ['date' => $row['graceEndsAt']->translatedFormat('j M Y')]) }}</p>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3"><x-badge :color="$row['tenant']->status->color()">{{ $row['tenant']->status->label() }}</x-badge></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>

        <x-card :heading="__('Newest charities')" :padded="false">
            <x-slot:actions>
                <a href="{{ route('admin.charities') }}" class="{{ $sectionLink }}">{{ __('See all') }}</a>
            </x-slot:actions>
            <ul class="divide-y divide-border">
                @forelse ($newest as $tenant)
                    <li>
                        <a href="{{ route('admin.charities.show', $tenant) }}" class="flex items-center gap-3 px-5 py-3 transition-colors duration-150 hover:bg-muted/50">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-sm font-bold text-primary-hover" aria-hidden="true">{{ mb_substr($tenant->name, 0, 1) }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-medium text-foreground">{{ $tenant->name }}</span>
                                <span class="block text-xs text-muted-foreground">{{ $tenant->created_at?->diffForHumans() }}</span>
                            </span>
                            <x-badge :color="$tenant->status->color()">{{ $tenant->status->label() }}</x-badge>
                        </a>
                    </li>
                @empty
                    <li class="px-5 py-4 text-sm text-muted-foreground">{{ __('No charities yet.') }}</li>
                @endforelse
            </ul>
        </x-card>

        <x-card :heading="__('Recent admin activity')" :padded="false" class="lg:col-span-3">
            <x-slot:actions>
                <a href="{{ route('admin.activity') }}" class="{{ $sectionLink }}">{{ __('See all') }}</a>
            </x-slot:actions>
            @if ($recentActions->isEmpty())
                <p class="px-5 py-6 text-sm text-muted-foreground">{{ __('Actions taken in this panel will appear here.') }}</p>
            @else
                <x-admin-activity-list :actions="$recentActions" />
            @endif
        </x-card>
    </div>
</x-layouts.admin>
