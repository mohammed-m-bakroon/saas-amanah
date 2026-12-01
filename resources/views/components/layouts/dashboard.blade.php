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
        ], fn (array $item): bool => $item['show']),
        __('Your charity') => array_filter([
            ['route' => 'tenant.site', 'active' => 'tenant.site', 'icon' => 'globe', 'label' => __('Site'), 'show' => $user->can('updateSettings', $currentTenant)],
            ['route' => 'tenant.team', 'active' => 'tenant.team', 'icon' => 'users', 'label' => __('Team'), 'show' => $user->can('manageTeam', $currentTenant)],
            ['route' => 'tenant.onboarding', 'active' => 'tenant.onboarding', 'icon' => 'swatch', 'label' => __('Branding & settings'), 'show' => $user->can('updateSettings', $currentTenant)],
            ['route' => 'tenant.billing', 'active' => 'tenant.billing', 'icon' => 'credit-card', 'label' => __('Billing'), 'show' => $user->can('manageBilling', $currentTenant)],
        ], fn (array $item): bool => $item['show']),
    ]);

    $navLink = 'relative flex min-h-11 items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors duration-150';
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ \App\Support\Locale::direction($locale) }}">
<head>
    @include('partials.head', ['pageTitle' => ($title ? $title.' · ' : '').$currentTenant->name])
</head>
<body class="min-h-screen bg-muted text-base leading-relaxed text-foreground antialiased"
    data-debug="{{ config('app.debug') ? '1' : '0' }}"
    data-error-messages="{{ json_encode([
        403 => __('You do not have permission to do that.'),
        404 => __('This page is no longer available. Please refresh it.'),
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
        class="fixed inset-y-0 start-0 z-40 flex w-72 flex-col border-e border-border bg-card transition-transform duration-200
               max-lg:invisible max-lg:ltr:-translate-x-full max-lg:rtl:translate-x-full
               max-lg:data-[open]:visible max-lg:data-[open]:translate-x-0">
        <div class="flex h-16 shrink-0 items-center gap-3 border-b border-border px-5">
            @if ($currentTenant->logoUrl())
                <img src="{{ $currentTenant->logoUrl() }}" alt="" width="36" height="36" class="size-9 shrink-0 rounded-lg border border-border bg-white object-contain p-0.5">
            @else
                <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-[var(--brand-primary)] font-bold text-[var(--brand-on-primary)]" aria-hidden="true">{{ mb_substr($currentTenant->name, 0, 1) }}</span>
            @endif
            <p class="min-w-0 flex-1 truncate font-bold text-foreground">{{ $currentTenant->name }}</p>
            <button type="button" data-sidebar-close class="inline-flex size-11 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground lg:hidden" aria-label="{{ __('Close menu') }}">
                <x-icon name="close" />
            </button>
        </div>

        <div class="flex flex-1 flex-col overflow-y-auto px-4 py-4">
            {{-- FR-05: tenant switcher, only for people in more than one charity. --}}
            @if ($myCharities->count() > 1)
                <details class="relative mb-4">
                    <summary class="flex min-h-11 list-none items-center justify-between gap-2 rounded-lg border border-border px-3 text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground [&::-webkit-details-marker]:hidden">
                        {{ __('Switch charity') }}
                        <x-icon name="chevron-down" class="size-4" />
                    </summary>
                    <ul class="absolute inset-x-0 z-10 mt-1 rounded-lg border border-border bg-card py-1 shadow-lg">
                        @foreach ($myCharities as $charity)
                            <li>
                                <a href="{{ $charity->url('dashboard') }}"
                                    @if ($currentTenant->is($charity)) aria-current="page" @endif
                                    @class([
                                        'block px-4 py-3 text-sm hover:bg-muted',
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
                                            // Active: tinted background plus an accent bar on the start edge of the sidebar.
                                            'bg-primary/10 font-semibold text-primary-hover before:absolute before:inset-y-2 before:-start-4 before:w-1 before:rounded-e-full before:bg-primary' => $active,
                                            'text-muted-foreground hover:bg-muted hover:text-foreground' => ! $active,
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
                    <div class="rounded-xl bg-primary p-4 text-on-primary">
                        <p class="font-semibold leading-snug">{{ __('Ready to start a new campaign?') }}</p>
                        <p class="mt-1 text-sm opacity-90">{{ __('Write it in both languages and publish when you are ready.') }}</p>
                        <a href="{{ route('tenant.campaigns.create') }}" class="mt-3 flex min-h-11 items-center justify-center gap-2 rounded-lg bg-card px-3 text-sm font-semibold text-primary-hover transition-colors duration-150 hover:bg-muted focus-visible:outline-white">
                            <x-icon name="plus" class="size-4" />
                            {{ __('New campaign') }}
                        </a>
                    </div>
                @endif

                <ul class="space-y-1 border-t border-border pt-4">
                    <li>
                        <a href="{{ $currentTenant->url() }}" class="{{ $navLink }} text-muted-foreground hover:bg-muted hover:text-foreground">
                            <x-icon name="external" class="rtl:-scale-x-100" />
                            {{ __('View public site') }}
                        </a>
                    </li>
                    <li>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="{{ $navLink }} w-full text-muted-foreground hover:bg-muted hover:text-foreground">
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
        <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-border bg-card px-4 lg:px-8">
            <button type="button" data-sidebar-open aria-controls="sidebar" aria-expanded="false"
                class="inline-flex size-11 shrink-0 items-center justify-center rounded-md text-foreground hover:bg-muted lg:hidden" aria-label="{{ __('Open menu') }}">
                <x-icon name="menu" class="size-6" />
            </button>

            @if ($canSeeCampaigns)
                <form method="GET" action="{{ route('tenant.campaigns') }}" role="search" class="relative w-full max-w-sm">
                    <label for="global-search" class="sr-only">{{ __('Search campaigns') }}</label>
                    <x-icon name="search" class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <input id="global-search" type="search" name="search" value="{{ request()->routeIs('tenant.campaigns') ? request('search') : '' }}"
                        placeholder="{{ __('Search campaigns…') }}" autocomplete="off"
                        class="block min-h-11 w-full rounded-lg border border-input bg-muted/60 pe-3 ps-9 text-sm text-foreground placeholder:text-muted-foreground">
                </form>
            @endif

            <div class="ms-auto flex shrink-0 items-center gap-4">
                <nav class="hidden text-sm sm:block" aria-label="{{ __('Language') }}">
                    @foreach (\App\Support\Locale::supported() as $code => $nativeName)
                        @if ($code !== $locale)
                            <a href="{{ route('locale.switch', $code) }}" lang="{{ $code }}" class="inline-flex min-h-11 items-center text-muted-foreground hover:text-foreground">{{ $nativeName }}</a>
                        @endif
                    @endforeach
                </nav>

                <div class="flex items-center gap-3 border-s border-border ps-4">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary/10 text-sm font-bold text-primary-hover" aria-hidden="true">{{ $initials }}</span>
                    <div class="hidden min-w-0 leading-tight md:block">
                        <p class="text-xs text-muted-foreground">{{ $role?->label() ?? '—' }}</p>
                        <p class="max-w-40 truncate text-sm font-semibold text-foreground">{{ $user->name }}</p>
                    </div>
                </div>
            </div>
        </header>

        <main id="main" tabindex="-1" class="mx-auto max-w-6xl px-4 py-8 focus:outline-none lg:px-8">
            {{ $slot }}
        </main>
    </div>
</body>
</html>
