@props(['title' => null])
@php
    use App\Domain\Accounts\Enums\TenantRole;

    $locale = app()->getLocale();
    $currentTenant = app(\App\Domain\Tenancy\TenantManager::class)->current() ?? abort(404);
    $user = auth()->user();
    $role = TenantRole::tryFrom((string) $user->getRoleNames()->first());
    $myCharities = $user->tenants()->orderBy('name')->get();

    // Main menu, filtered by what this member may do.
    $nav = array_filter([
        ['route' => 'tenant.dashboard', 'active' => 'tenant.dashboard', 'icon' => 'home', 'label' => __('Overview'), 'show' => true],
        ['route' => 'tenant.campaigns', 'active' => 'tenant.campaigns*', 'icon' => 'megaphone', 'label' => __('Campaigns'), 'show' => $user->can('viewCampaigns', $currentTenant)],
        ['route' => 'tenant.site', 'active' => 'tenant.site', 'icon' => 'globe', 'label' => __('Site'), 'show' => $user->can('updateSettings', $currentTenant)],
        ['route' => 'tenant.team', 'active' => 'tenant.team', 'icon' => 'users', 'label' => __('Team'), 'show' => $user->can('manageTeam', $currentTenant)],
        ['route' => 'tenant.onboarding', 'active' => 'tenant.onboarding', 'icon' => 'swatch', 'label' => __('Branding & settings'), 'show' => $user->can('updateSettings', $currentTenant)],
    ], fn (array $item): bool => $item['show']);

    $navLink = 'flex min-h-11 items-center gap-3 rounded-md px-3 py-2 font-medium transition-colors duration-150';
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ \App\Support\Locale::direction($locale) }}">
<head>
    @include('partials.head', ['pageTitle' => ($title ? $title.' · ' : '').$currentTenant->name])
</head>
<body class="min-h-screen bg-background text-base leading-relaxed text-foreground antialiased"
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
        <div class="h-1 shrink-0 bg-[var(--brand-primary)]"></div>

        <div class="flex items-center gap-3 px-5 pb-4 pt-5">
            @if ($currentTenant->logoUrl())
                <img src="{{ $currentTenant->logoUrl() }}" alt="" width="40" height="40" class="size-10 shrink-0 rounded-md border border-border bg-white object-contain p-0.5">
            @endif
            <p class="min-w-0 flex-1 truncate text-lg font-bold text-foreground">{{ $currentTenant->name }}</p>
            <button type="button" data-sidebar-close class="inline-flex size-11 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground lg:hidden" aria-label="{{ __('Close menu') }}">
                <x-icon name="close" />
            </button>
        </div>

        {{-- FR-05: tenant switcher, only for people in more than one charity. --}}
        @if ($myCharities->count() > 1)
            <details class="relative mx-3 mb-2">
                <summary class="flex min-h-11 list-none items-center justify-between gap-2 rounded-md border border-border px-3 text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground [&::-webkit-details-marker]:hidden">
                    {{ __('Switch charity') }}
                    <x-icon name="chevron-down" class="size-4" />
                </summary>
                <ul class="absolute inset-x-0 z-10 mt-1 rounded-md border border-border bg-card py-1 shadow-lg">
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

        <nav class="flex-1 overflow-y-auto px-3 py-2" aria-label="{{ __('Dashboard') }}">
            <ul class="space-y-1">
                @foreach ($nav as $item)
                    @php($active = request()->routeIs($item['active']))
                    <li>
                        <a href="{{ route($item['route']) }}" @if ($active) aria-current="page" @endif
                            @class([
                                $navLink,
                                'bg-primary/10 text-primary-hover' => $active,
                                'text-muted-foreground hover:bg-muted hover:text-foreground' => ! $active,
                            ])>
                            <x-icon :name="$item['icon']" />
                            {{ $item['label'] }}
                        </a>
                    </li>
                @endforeach
            </ul>

            <div class="mt-4 border-t border-border pt-4">
                <a href="{{ $currentTenant->url() }}" class="{{ $navLink }} text-muted-foreground hover:bg-muted hover:text-foreground">
                    <x-icon name="external" class="rtl:-scale-x-100" />
                    {{ __('View public site') }}
                </a>
            </div>
        </nav>

        <div class="border-t border-border p-4">
            <p class="truncate font-medium text-foreground">{{ $user->name }}</p>
            <p class="text-sm text-muted-foreground">{{ $role?->label() ?? '—' }}</p>
            <form method="POST" action="{{ route('logout') }}" class="mt-2">
                @csrf
                <button type="submit" class="inline-flex min-h-11 items-center gap-2 text-sm font-medium text-muted-foreground hover:text-foreground">
                    <x-icon name="logout" class="rtl:-scale-x-100" />
                    {{ __('Log out') }}
                </button>
            </form>
        </div>
    </aside>

    <div class="lg:ps-72">
        <header class="sticky top-0 z-20 flex min-h-14 items-center gap-3 border-b border-border bg-card/95 px-4 backdrop-blur lg:px-8">
            <button type="button" data-sidebar-open aria-controls="sidebar" aria-expanded="false"
                class="inline-flex size-11 items-center justify-center rounded-md text-foreground hover:bg-muted lg:hidden" aria-label="{{ __('Open menu') }}">
                <x-icon name="menu" class="size-6" />
            </button>
            <p class="truncate font-semibold text-foreground lg:hidden">{{ $currentTenant->name }}</p>

            <nav class="ms-auto flex items-center gap-4 text-sm" aria-label="{{ __('Language') }}">
                @foreach (\App\Support\Locale::supported() as $code => $nativeName)
                    @if ($code !== $locale)
                        <a href="{{ route('locale.switch', $code) }}" lang="{{ $code }}" class="inline-flex min-h-11 items-center text-muted-foreground hover:text-foreground">{{ $nativeName }}</a>
                    @endif
                @endforeach
            </nav>
        </header>

        <main id="main" tabindex="-1" class="mx-auto max-w-5xl px-4 py-8 focus:outline-none lg:px-8">
            {{ $slot }}
        </main>
    </div>
</body>
</html>
