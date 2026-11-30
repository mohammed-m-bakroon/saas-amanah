@php
    use App\Support\Money;

    $canManageCampaigns = auth()->user()->can('manageCampaigns', $tenant);
    $canManageTeam = auth()->user()->can('manageTeam', $tenant);
    $stats = array_filter([
        ['label' => __('Published campaigns'), 'value' => $publishedCount, 'show' => true],
        ['label' => __('Drafts'), 'value' => $draftCount, 'show' => true],
        ['label' => __('Team members'), 'value' => $memberCount, 'show' => true],
        ['label' => __('Pending invitations'), 'value' => $pendingInvitationCount, 'show' => $canManageTeam],
    ], fn (array $stat): bool => $stat['show']);
@endphp
<x-layouts.dashboard :title="__('Overview')">
    @if (session('status'))
        <p class="mb-6 rounded-md border border-success/20 bg-success-bg p-3 text-sm text-success" role="status">{{ session('status') }}</p>
    @endif

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-foreground">{{ __('Overview') }}</h1>
            <p class="mt-1 text-muted-foreground">{{ __('Welcome back, :name.', ['name' => auth()->user()->name]) }}</p>
        </div>
        @if ($canManageCampaigns)
            <a href="{{ route('tenant.campaigns.create') }}" class="inline-flex min-h-11 items-center gap-2 rounded-md bg-primary px-4 py-2 font-semibold text-on-primary transition-colors duration-150 hover:bg-primary-hover">
                <x-icon name="plus" />
                {{ __('New campaign') }}
            </a>
        @endif
    </div>

    <dl @class([
        'mt-6 grid gap-4 sm:grid-cols-3',
        'lg:grid-cols-4' => count($stats) === 4,
    ])>
        @foreach ($stats as $stat)
            <div class="rounded-lg border border-border bg-card p-5">
                <dt class="text-sm text-muted-foreground">{{ $stat['label'] }}</dt>
                <dd class="mt-1 text-3xl font-bold text-foreground">{{ \Illuminate\Support\Number::format($stat['value'], locale: app()->getLocale()) }}</dd>
            </div>
        @endforeach
    </dl>

    <div class="mt-8 grid gap-6 lg:grid-cols-3">
        <section class="rounded-lg border border-border bg-card lg:col-span-2" aria-labelledby="recent-heading">
            <div class="flex items-center justify-between gap-4 border-b border-border px-5 py-3">
                <h2 id="recent-heading" class="font-semibold text-foreground">{{ __('Recent campaigns') }}</h2>
                <a href="{{ route('tenant.campaigns') }}" class="inline-flex min-h-11 items-center text-sm font-medium text-primary underline underline-offset-2 hover:text-primary-hover">{{ __('All campaigns') }}</a>
            </div>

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
                        <li class="px-5 py-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="min-w-0 truncate font-medium text-foreground">{{ $campaign->title }}</p>
                                <x-campaign-status :status="$campaign->status" />
                            </div>
                            <div class="mt-2 flex items-center gap-3">
                                <x-progress-bar :value="$campaign->progressPercent()" :label="__('Donations raised')" />
                                <span class="shrink-0 text-sm text-muted-foreground">{{ \Illuminate\Support\Number::percentage($campaign->progressPercent(), locale: app()->getLocale()) }}</span>
                            </div>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{ __(':raised raised of :goal', [
                                    'raised' => Money::format($campaign->raised_amount, $campaign->currency),
                                    'goal' => Money::format($campaign->goal_amount, $campaign->currency),
                                ]) }}
                            </p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="rounded-lg border border-border bg-card p-5" aria-labelledby="site-heading">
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
                <a href="{{ route('tenant.onboarding') }}" class="mt-4 inline-flex min-h-11 items-center text-sm font-medium text-primary underline underline-offset-2 hover:text-primary-hover">{{ __('Branding & settings') }}</a>
            @endcan
        </section>
    </div>
</x-layouts.dashboard>
