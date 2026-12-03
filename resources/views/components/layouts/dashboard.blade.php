@props(['title' => null])
@php
    use App\Domain\Accounts\Enums\TenantRole;

    $locale = app()->getLocale();
    $currentTenant = app(\App\Domain\Tenancy\TenantManager::class)->current() ?? abort(404);
    $user = auth()->user();
    $role = TenantRole::tryFrom((string) $user->getRoleNames()->first());
    $myCharities = $user->tenants()->orderBy('name')->get();
    $canSeeCampaigns = $user->can('viewCampaigns', $currentTenant);
    $canManageCampaigns = $user->can('manageCampaigns', $currentTenant);
    $initials = collect(preg_split('/\s+/u', trim($user->name)) ?: [])->filter()->take(2)
        ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');

    // Main menu in groups, filtered by what this member may do. Empty groups are dropped.
    $groups = array_filter([
        __('Menu') => array_filter([
            ['route' => 'tenant.dashboard', 'active' => 'tenant.dashboard', 'icon' => 'home', 'label' => __('Overview'), 'show' => true],
            ['route' => 'tenant.campaigns', 'active' => 'tenant.campaigns*', 'icon' => 'megaphone', 'label' => __('Campaigns'), 'show' => $canSeeCampaigns],
            ['route' => 'tenant.donors', 'active' => 'tenant.donors', 'icon' => 'heart', 'label' => __('Donors'), 'show' => $user->can('viewDonors', $currentTenant)],
        ], fn (array $item): bool => $item['show']),
        __('Your charity') => array_filter([
            ['route' => 'tenant.site', 'active' => 'tenant.site', 'icon' => 'globe', 'label' => __('Site'), 'show' => $user->can('updateSettings', $currentTenant)],
            ['route' => 'tenant.team', 'active' => 'tenant.team', 'icon' => 'users', 'label' => __('Team'), 'show' => $user->can('manageTeam', $currentTenant)],
            ['route' => 'tenant.activity', 'active' => 'tenant.activity', 'icon' => 'clock', 'label' => __('Activity'), 'show' => $user->can('viewActivity', $currentTenant)],
            ['route' => 'tenant.onboarding', 'active' => 'tenant.onboarding', 'icon' => 'swatch', 'label' => __('Branding & settings'), 'show' => $user->can('updateSettings', $currentTenant)],
            ['route' => 'tenant.payments', 'active' => 'tenant.payments', 'icon' => 'banknotes', 'label' => __('Payments'), 'show' => $user->can('managePayments', $currentTenant)],
            ['route' => 'tenant.billing', 'active' => 'tenant.billing', 'icon' => 'credit-card', 'label' => __('Billing'), 'show' => $user->can('manageBilling', $currentTenant)],
        ], fn (array $item): bool => $item['show']),
    ]);

    $navLink = 'flex min-h-11 items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium transition-colors duration-150';
    $iconButton = 'inline-flex size-11 shrink-0 items-center justify-center rounded-xl text-muted-foreground transition-colors duration-150 hover:bg-canvas hover:text-foreground';
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ \App\Support\Locale::direction($locale) }}">
<head>
    @include('partials.head', ['pageTitle' => ($title ? $title.' · ' : '').$currentTenant->name])
</head>
<body class="theme-dashboard min-h-screen bg-canvas text-base leading-relaxed text-foreground antialiased"
    data-debug="{{ config('app.debug') ? '1' : '0' }}"
    data-error-messages="{{ json_encode([
        403 => __('You do not have permission to do that.'),
        404 => __('This page is no longer available. Please refresh it.'),
        423 => __('Your charity is read-only, so changes are paused. The Owner can reactivate it from Billing.'),
        429 => __('Too many requests. Please wait a moment and try again.'),
        'default' => __('Something went wrong. Please try again.'),
        'close' => __('Close'),
    ], JSON_UNESCAPED_UNICODE) }}">
    <a href="#main" class="sr-only rounded-md bg-primary px-4 py-2 font-semibold text-on-primary focus:not-sr-only focus:fixed focus:start-4 focus:top-4 focus:z-[60]">
        {{ __('Skip to content') }}
    </a>

    {{-- Phone/tablet: the sidebar slides in over the page (resources/js/dashboard-nav.js). --}}
    <div data-sidebar-backdrop hidden class="fixed inset-0 z-30 bg-foreground/40 lg:hidden"></div>

    <aside id="sidebar" data-sidebar aria-label="{{ __('Main menu') }}"
        class="fixed inset-y-0 start-0 z-40 flex w-72 flex-col bg-card shadow-xl transition-transform duration-200
               max-lg:invisible max-lg:ltr:-translate-x-full max-lg:rtl:translate-x-full
               max-lg:data-[open]:visible max-lg:data-[open]:translate-x-0
               lg:inset-y-4 lg:start-4 lg:w-64 lg:rounded-2xl lg:shadow-sm lg:ring-1 lg:ring-foreground/5">
        <div class="flex h-20 shrink-0 items-center gap-3 px-5">
            @if ($currentTenant->logoUrl())
                <img src="{{ $currentTenant->logoUrl() }}" alt="" width="36" height="36" class="size-9 shrink-0 rounded-lg border border-border bg-white object-contain p-0.5">
            @else
                <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-[var(--brand-primary)] font-bold text-[var(--brand-on-primary)]" aria-hidden="true">{{ mb_substr($currentTenant->name, 0, 1) }}</span>
            @endif
            <p class="min-w-0 flex-1 truncate font-bold text-primary-hover">{{ $currentTenant->name }}</p>
            <button type="button" data-sidebar-close class="{{ $iconButton }} lg:hidden" aria-label="{{ __('Close menu') }}">
                <x-icon name="close" />
            </button>
        </div>

        <div class="flex flex-1 flex-col overflow-y-auto px-4 pb-4">
            {{-- FR-05: tenant switcher, only for people in more than one charity. --}}
            @if ($myCharities->count() > 1)
                <details class="relative mb-4">
                    <summary class="flex min-h-11 list-none items-center justify-between gap-2 rounded-xl bg-canvas px-3 text-sm font-medium text-muted-foreground hover:text-foreground [&::-webkit-details-marker]:hidden">
                        {{ __('Switch charity') }}
                        <x-icon name="chevron-down" class="size-4" />
                    </summary>
                    <ul class="absolute inset-x-0 z-10 mt-1 rounded-lg border border-border bg-card py-1 shadow-lg">
                        @foreach ($myCharities as $charity)
                            <li>
                                <a href="{{ $charity->url('dashboard') }}"
                                    @if ($currentTenant->is($charity)) aria-current="page" @endif
                                    @class([
                                        'block px-4 py-3 text-sm hover:bg-canvas',
                                        'font-semibold text-primary' => $currentTenant->is($charity),
                                    ])>{{ $charity->name }}</a>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif

            <nav aria-label="{{ __('Dashboard') }}" class="space-y-6">
                @foreach ($groups as $groupLabel => $items)
                    <div>
                        <p class="px-3 pb-2 text-xs font-medium text-muted-foreground" id="nav-{{ $loop->index }}">{{ $groupLabel }}</p>
                        <ul class="space-y-1" aria-labelledby="nav-{{ $loop->index }}">
                            @foreach ($items as $item)
                                @php($active = request()->routeIs($item['active']))
                                <li>
                                    <a href="{{ route($item['route']) }}" @if ($active) aria-current="page" @endif
                                        @class([
                                            $navLink,
                                            // Active: a soft orange pill (dashboard v3).
                                            'bg-primary/10 font-semibold text-primary-hover' => $active,
                                            'text-muted-foreground hover:bg-canvas hover:text-foreground' => ! $active,
                                        ])>
                                        <x-icon :name="$item['icon']" />
                                        {{ $item['label'] }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </nav>

            <div class="mt-auto space-y-4 pt-6">
                @if ($canManageCampaigns && ! request()->routeIs('tenant.campaigns.create'))
                    <div class="rounded-xl bg-canvas p-4">
                        <p class="font-semibold leading-snug text-foreground">{{ __('Ready to start a new campaign?') }}</p>
                        <p class="mt-1 text-sm text-muted-foreground">{{ __('Write it in both languages and publish when you are ready.') }}</p>
                        <a href="{{ route('tenant.campaigns.create') }}" class="mt-3 flex min-h-11 items-center justify-center gap-2 rounded-lg bg-primary px-3 text-sm font-semibold text-on-primary transition-colors duration-150 hover:bg-primary-hover">
                            <x-icon name="plus" class="size-4" />
                            {{ __('New campaign') }}
                        </a>
                    </div>
                @endif

                <ul class="space-y-1 border-t border-border pt-3">
                    <li>
                        <a href="{{ $currentTenant->url() }}" class="{{ $navLink }} text-muted-foreground hover:bg-canvas hover:text-foreground">
                            <x-icon name="external" class="rtl:-scale-x-100" />
                            {{ __('View public site') }}
                        </a>
                    </li>
                    <li>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="{{ $navLink }} w-full text-muted-foreground hover:bg-canvas hover:text-foreground">
                                <x-icon name="logout" class="rtl:-scale-x-100" />
                                {{ __('Log out') }}
                            </button>
                        </form>
                    </li>
                </ul>
            </div>
        </div>
    </aside>

    <div class="lg:ps-72">
        {{-- Top bar: its own floating card (dashboard v3); the canvas strip above it hides content scrolling under it. --}}
        <div class="sticky top-0 z-20 bg-canvas px-4 pt-4 lg:pe-4 lg:ps-0">
            <header class="flex h-16 items-center gap-3 rounded-2xl bg-card px-3 shadow-sm ring-1 ring-foreground/5 sm:px-4">
                <button type="button" data-sidebar-open aria-controls="sidebar" aria-expanded="false"
                    class="{{ $iconButton }} text-foreground lg:hidden" aria-label="{{ __('Open menu') }}">
                    <x-icon name="menu" class="size-6" />
                </button>

                @if ($canSeeCampaigns)
                    <form method="GET" action="{{ route('tenant.campaigns') }}" role="search" class="relative w-full max-w-xs">
                        <label for="global-search" class="sr-only">{{ __('Search campaigns') }}</label>
                        <x-icon name="search" class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                        <input id="global-search" type="search" name="search" value="{{ request()->routeIs('tenant.campaigns') ? request('search') : '' }}"
                            placeholder="{{ __('Search campaigns…') }}" autocomplete="off"
                            class="block min-h-11 w-full rounded-xl border-0 bg-canvas pe-3 ps-9 text-sm text-foreground ring-1 ring-transparent placeholder:text-muted-foreground focus:bg-card focus:ring-input">
                    </form>
                @endif

                <div class="ms-auto flex shrink-0 items-center gap-2 sm:gap-3">
                    <nav class="hidden sm:block" aria-label="{{ __('Language') }}">
                        @foreach (\App\Support\Locale::supported() as $code => $nativeName)
                            @if ($code !== $locale)
                                <a href="{{ route('locale.switch', $code) }}" lang="{{ $code }}"
                                    class="inline-flex min-h-11 items-center gap-2 rounded-xl px-3 text-sm font-medium text-muted-foreground ring-1 ring-border transition-colors duration-150 hover:bg-canvas hover:text-foreground">
                                    <x-icon name="globe" class="size-4" />{{ $nativeName }}
                                </a>
                            @endif
                        @endforeach
                    </nav>

                    <div class="flex items-center gap-3 border-s border-border ps-3">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary/10 text-sm font-bold text-primary-hover" aria-hidden="true">{{ $initials }}</span>
                        <div class="hidden min-w-0 leading-tight md:block">
                            <p class="max-w-40 truncate text-sm font-semibold text-foreground">{{ $user->name }}</p>
                            <p class="text-xs text-muted-foreground">{{ $role?->label() ?? '—' }}</p>
                        </div>
                    </div>
                </div>
            </header>
        </div>

        <main id="main" tabindex="-1" class="mx-auto max-w-7xl px-4 py-6 focus:outline-none lg:pe-4 lg:ps-0">
            {{-- FR-10: everything stays visible, changes are refused (ReadOnlyGuard). --}}
            @if ($currentTenant->isReadOnly())
                <div class="mb-6 flex flex-wrap items-start gap-3 rounded-2xl bg-destructive/5 p-4 ring-1 ring-destructive/25" role="status">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-destructive/10 text-destructive"><x-icon name="warning" /></span>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-destructive">{{ __('Your charity is read-only') }}</p>
                        <p class="mt-0.5 text-sm text-foreground">
                            {{ __('Your team can still see everything, but changes are paused until the plan is paid. Nothing is deleted.') }}
                        </p>
                    </div>
                    @can('manageBilling', $currentTenant)
                        @unless (request()->routeIs('tenant.billing'))
                            <a href="{{ route('tenant.billing') }}" class="inline-flex min-h-11 shrink-0 items-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-on-primary transition-colors duration-150 hover:bg-primary-hover">
                                <x-icon name="credit-card" class="size-5" />{{ __('Reactivate in Billing') }}
                            </a>
                        @endunless
                    @else
                        <p class="text-sm text-muted-foreground sm:self-center">{{ __('Only the charity Owner can reactivate it.') }}</p>
                    @endcan
                </div>
            @endif

            {{ $slot }}
        </main>
    </div>
</body>
</html>
