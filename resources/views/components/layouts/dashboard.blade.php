@props(['title' => null])
@php
    use App\Domain\Accounts\Enums\TenantRole;

    /*
     * Dashboard v4: the same shell for every charity and every member.
     * - Amanah colors only (a charity's own colors stay on its public site).
     * - The same menu for everyone: items a member may not open are shown locked, with who can.
     * - A fixed white sidebar and top bar; each page starts with <x-page-header>.
     */
    $locale = app()->getLocale();
    $currentTenant = app(\App\Domain\Tenancy\TenantManager::class)->current() ?? abort(404);
    $user = auth()->user();
    $role = TenantRole::tryFrom((string) $user->getRoleNames()->first());
    // FR-24: a Super Admin looking at this charity from /admin (read-only).
    $inspecting = app(\App\Domain\Platform\Inspection::class)->active();
    // The public demo charity: everyone may look, nobody can change anything.
    $demo = $currentTenant->isDemo() && ! $inspecting;
    $myCharities = $user->tenants()->orderBy('name')->get();
    $canSeeCampaigns = $user->can('viewCampaigns', $currentTenant);
    $initials = collect(preg_split('/\s+/u', trim($user->name)) ?: [])->filter()->take(2)
        ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');

    $ownersAndAdmins = __('Owners and Admins only');
    $ownersOnly = __('Owners only');
    $groups = [
        __('Main') => [
            ['route' => 'tenant.dashboard', 'active' => 'tenant.dashboard', 'icon' => 'home', 'label' => __('Overview'), 'allowed' => true, 'who' => null],
            ['route' => 'tenant.campaigns', 'active' => 'tenant.campaigns*', 'icon' => 'megaphone', 'label' => __('Campaigns'), 'allowed' => $canSeeCampaigns, 'who' => null],
            ['route' => 'tenant.donors', 'active' => 'tenant.donors', 'icon' => 'heart', 'label' => __('Donors'), 'allowed' => $user->can('viewDonors', $currentTenant), 'who' => null],
            ['route' => 'tenant.activity', 'active' => 'tenant.activity', 'icon' => 'clock', 'label' => __('Activity'), 'allowed' => $user->can('viewActivity', $currentTenant), 'who' => $ownersAndAdmins],
        ],
        __('Your charity') => [
            ['route' => 'tenant.site', 'active' => 'tenant.site', 'icon' => 'globe', 'label' => __('Site'), 'allowed' => $user->can('updateSettings', $currentTenant), 'who' => $ownersAndAdmins],
            ['route' => 'tenant.onboarding', 'active' => 'tenant.onboarding', 'icon' => 'swatch', 'label' => __('Branding & settings'), 'allowed' => $user->can('updateSettings', $currentTenant), 'who' => $ownersAndAdmins],
            ['route' => 'tenant.team', 'active' => 'tenant.team', 'icon' => 'users', 'label' => __('Team'), 'allowed' => $user->can('manageTeam', $currentTenant), 'who' => $ownersAndAdmins],
            ['route' => 'tenant.payments', 'active' => 'tenant.payments', 'icon' => 'banknotes', 'label' => __('Payments'), 'allowed' => $user->can('managePayments', $currentTenant), 'who' => $ownersOnly],
            ['route' => 'tenant.billing', 'active' => 'tenant.billing', 'icon' => 'credit-card', 'label' => __('Billing'), 'allowed' => $user->can('manageBilling', $currentTenant), 'who' => $ownersOnly],
        ],
    ];

    // Soft look: rounded items; the open page gets a tinted pill and a bar on the sidebar's inner edge.
    $navLink = 'relative flex min-h-11 items-center gap-3 rounded-xl px-3 py-2 text-sm transition-colors duration-150';
    $navActive = 'bg-primary/10 font-semibold text-primary-hover before:absolute before:inset-y-2 before:-start-3 before:w-1 before:rounded-e-full before:bg-primary';
    $iconButton = 'inline-flex size-11 shrink-0 items-center justify-center rounded-full text-muted-foreground transition-colors duration-150 hover:bg-muted hover:text-foreground';
    $menuItem = 'flex min-h-11 w-full items-center gap-3 px-4 text-sm text-foreground transition-colors duration-150 hover:bg-muted';
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ \App\Support\Locale::direction($locale) }}">
<head>
    @include('partials.theme-script')
    @include('partials.head', ['pageTitle' => ($title ? $title.' · ' : '').$currentTenant->name])
</head>
<body class="min-h-screen bg-canvas text-base leading-relaxed text-foreground antialiased"
    data-debug="{{ config('app.debug') ? '1' : '0' }}"
    data-error-messages="{{ json_encode([
        403 => __('You do not have permission to do that.'),
        404 => __('This page is no longer available. Please refresh it.'),
        423 => match (true) {
            $inspecting => __('You are viewing this charity as a platform admin, so nothing can be changed.'),
            $demo => __('This is a demo charity: you can look around, but changes are turned off.'),
            default => __('Your charity is read-only, so changes are paused. The Owner can reactivate it from Billing.'),
        },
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
        class="fixed inset-y-0 start-0 z-40 flex w-64 flex-col border-e border-border/60 bg-card transition-transform duration-200
               max-lg:invisible max-lg:shadow-xl max-lg:ltr:-translate-x-full max-lg:rtl:translate-x-full
               max-lg:data-[open]:visible max-lg:data-[open]:translate-x-0">
        <div class="flex h-16 shrink-0 items-center gap-3 border-b border-border/60 px-4">
            @if ($currentTenant->logoUrl())
                <img src="{{ $currentTenant->logoUrl() }}" alt="" width="36" height="36" class="size-9 shrink-0 rounded-xl border border-border bg-white object-contain p-0.5">
            @else
                <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-primary font-bold text-on-primary" aria-hidden="true">{{ mb_substr($currentTenant->name, 0, 1) }}</span>
            @endif
            <div class="min-w-0 flex-1 leading-tight">
                <p class="truncate font-semibold text-foreground">{{ $currentTenant->name }}</p>
                <p class="truncate text-xs text-muted-foreground">{{ __('Charity dashboard') }}</p>
            </div>
            <button type="button" data-sidebar-close class="{{ $iconButton }} lg:hidden" aria-label="{{ __('Close menu') }}">
                <x-icon name="close" />
            </button>
        </div>

        <nav aria-label="{{ __('Dashboard') }}" class="flex-1 space-y-6 overflow-y-auto px-3 py-5">
            @foreach ($groups as $groupLabel => $items)
                <div>
                    <p class="px-3 pb-2 text-xs font-semibold uppercase tracking-wide text-muted-foreground" id="nav-{{ $loop->index }}">{{ $groupLabel }}</p>
                    <ul class="space-y-0.5" aria-labelledby="nav-{{ $loop->index }}">
                        @foreach ($items as $item)
                            @php($active = request()->routeIs($item['active']))
                            <li>
                                @if ($item['allowed'])
                                    <a href="{{ route($item['route']) }}" @if ($active) aria-current="page" @endif
                                        @class([
                                            $navLink,
                                            $navActive => $active,
                                            'font-medium text-muted-foreground hover:bg-muted hover:text-foreground' => ! $active,
                                        ])>
                                        <x-icon :name="$item['icon']" class="size-5" />
                                        {{ $item['label'] }}
                                    </a>
                                @else
                                    {{-- Same menu for everyone: this member sees the page exists and who can open it. --}}
                                    <span class="{{ $navLink }} cursor-not-allowed font-medium text-muted-foreground" aria-disabled="true" title="{{ $item['who'] }}">
                                        <x-icon :name="$item['icon']" class="size-5 opacity-60" />
                                        <span class="min-w-0 flex-1">
                                            {{ $item['label'] }}
                                            <span class="sr-only">({{ $item['who'] }})</span>
                                        </span>
                                        <x-icon name="lock" class="size-4 opacity-70" />
                                    </span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </nav>

        <div class="shrink-0 border-t border-border/60 p-3">
            <a href="{{ $currentTenant->url() }}" class="{{ $navLink }} font-medium text-muted-foreground hover:bg-muted hover:text-foreground">
                <x-icon name="external" class="size-5 rtl:-scale-x-100" />
                {{ __('View public site') }}
            </a>
        </div>
    </aside>

    <div class="lg:ps-64">
        @if ($inspecting)
            {{-- FR-24: the Super Admin always sees they are inside someone else's charity, and how to leave. --}}
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 bg-foreground px-4 py-2.5 text-sm text-background sm:px-6 lg:px-8" role="status">
                <x-icon name="shield" class="size-5 shrink-0" />
                <p class="min-w-0 flex-1">
                    <span class="font-semibold">{{ __('Viewing :charity as a platform admin.', ['charity' => $currentTenant->name]) }}</span>
                    <span class="opacity-80">{{ __('Read-only: nothing you do here is saved.') }}</span>
                </p>
                <form method="POST" action="{{ route('admin.inspect.stop') }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="inline-flex min-h-10 items-center gap-2 rounded-full bg-background/15 px-4 font-semibold text-background transition-colors duration-150 hover:bg-background/25">
                        <x-icon name="logout" class="size-4 rtl:-scale-x-100" />{{ __('Back to admin') }}
                    </button>
                </form>
            </div>
        @elseif ($demo)
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 bg-primary px-4 py-2.5 text-sm text-on-primary sm:px-6 lg:px-8" role="status">
                <x-icon name="info" class="size-5 shrink-0" />
                <p class="min-w-0 flex-1">
                    <span class="font-semibold">{{ __('You are exploring a demo charity.') }}</span>
                    <span class="opacity-90">{{ __('Open any page you like: changes are turned off, so nothing is saved.') }}</span>
                </p>
                <a href="{{ route('register') }}" class="inline-flex min-h-10 items-center gap-2 rounded-full bg-on-primary/15 px-4 font-semibold text-on-primary transition-colors duration-150 hover:bg-on-primary/25">
                    {{ __('Register your charity') }}
                </a>
            </div>
        @endif
        <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-border/60 bg-card/90 px-4 backdrop-blur sm:px-6 lg:px-8">
            <button type="button" data-sidebar-open aria-controls="sidebar" aria-expanded="false"
                class="{{ $iconButton }} -ms-2 text-foreground lg:hidden" aria-label="{{ __('Open menu') }}">
                <x-icon name="menu" class="size-6" />
            </button>

            @if ($canSeeCampaigns)
                <form method="GET" action="{{ route('tenant.campaigns') }}" role="search" class="relative w-full max-w-sm">
                    <label for="global-search" class="sr-only">{{ __('Search campaigns') }}</label>
                    <x-icon name="search" class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <input id="global-search" type="search" name="search" value="{{ request()->routeIs('tenant.campaigns') ? request('search') : '' }}"
                        placeholder="{{ __('Search campaigns…') }}" autocomplete="off"
                        class="block min-h-10 w-full rounded-full border border-transparent bg-muted pe-4 ps-9 text-sm text-foreground placeholder:text-muted-foreground focus:border-input focus:bg-card">
                </form>
            @endif

            <div class="ms-auto flex shrink-0 items-center gap-1">
                <x-theme-toggle />
                @foreach (\App\Support\Locale::supported() as $code => $nativeName)
                    @if ($code !== $locale)
                        <a href="{{ route('locale.switch', $code) }}" lang="{{ $code }}"
                            class="hidden min-h-10 items-center gap-2 rounded-full px-3 text-sm font-medium text-muted-foreground transition-colors duration-150 hover:bg-muted hover:text-foreground sm:inline-flex">
                            <x-icon name="globe" class="size-4" />{{ $nativeName }}
                        </a>
                    @endif
                @endforeach

                {{-- Account menu: who you are, switch charity (FR-05), language on phones, log out. --}}
                <details class="relative">
                    <summary class="flex min-h-11 list-none items-center gap-2 rounded-full px-2 transition-colors duration-150 hover:bg-muted [&::-webkit-details-marker]:hidden"
                        aria-label="{{ __('Account menu') }}">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-sm font-bold text-primary-hover" aria-hidden="true">{{ $initials }}</span>
                        <span class="hidden min-w-0 text-start leading-tight md:block">
                            <span class="block max-w-40 truncate text-sm font-semibold text-foreground">{{ $user->name }}</span>
                            <span class="block text-xs text-muted-foreground">{{ $inspecting ? __('Platform admin') : ($role?->label() ?? '—') }}</span>
                        </span>
                        <x-icon name="chevron-down" class="hidden size-4 text-muted-foreground md:block" />
                    </summary>
                    <div class="absolute end-0 z-40 mt-2 w-64 overflow-hidden rounded-2xl border border-border/60 bg-card py-1 shadow-soft">
                        <div class="border-b border-border px-4 py-3">
                            <p class="truncate text-sm font-semibold text-foreground">{{ $user->name }}</p>
                            <p class="truncate text-xs text-muted-foreground" dir="ltr">{{ $user->email }}</p>
                        </div>
                        @if ($myCharities->count() > 1)
                            <p class="px-4 pb-1 pt-3 text-xs font-semibold uppercase tracking-wide text-muted-foreground">{{ __('Switch charity') }}</p>
                            <ul>
                                @foreach ($myCharities as $charity)
                                    <li>
                                        <a href="{{ $charity->url('dashboard') }}" @if ($currentTenant->is($charity)) aria-current="page" @endif
                                            @class([$menuItem, 'font-semibold text-primary-hover' => $currentTenant->is($charity)])>
                                            <x-icon name="building" class="size-4 text-muted-foreground" />{{ $charity->name }}
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                            <div class="my-1 border-t border-border"></div>
                        @endif
                        @foreach (\App\Support\Locale::supported() as $code => $nativeName)
                            @if ($code !== $locale)
                                <a href="{{ route('locale.switch', $code) }}" lang="{{ $code }}" class="{{ $menuItem }} sm:hidden">
                                    <x-icon name="globe" class="size-4 text-muted-foreground" />{{ $nativeName }}
                                </a>
                            @endif
                        @endforeach
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="{{ $menuItem }}">
                                <x-icon name="logout" class="size-4 text-muted-foreground rtl:-scale-x-100" />{{ __('Log out') }}
                            </button>
                        </form>
                    </div>
                </details>
            </div>
        </header>

        <main id="main" tabindex="-1" class="mx-auto max-w-7xl px-4 py-8 focus:outline-none sm:px-6 lg:px-8">
            {{-- FR-10: everything stays visible, changes are refused (ReadOnlyGuard). --}}
            @if ($currentTenant->isReadOnly() && ! $inspecting)
                <div class="mb-6 flex flex-wrap items-start gap-3 rounded-2xl border border-destructive/20 bg-destructive/5 p-4" role="status">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-destructive/10 text-destructive"><x-icon name="warning" /></span>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-destructive">{{ __('Your charity is read-only') }}</p>
                        <p class="mt-0.5 text-sm text-foreground">
                            {{ __('Your team can still see everything, but changes are paused until the plan is paid. Nothing is deleted.') }}
                        </p>
                    </div>
                    @can('manageBilling', $currentTenant)
                        @unless (request()->routeIs('tenant.billing'))
                            <a href="{{ route('tenant.billing') }}" class="inline-flex min-h-11 shrink-0 items-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-on-primary transition-colors duration-150 hover:bg-primary-hover">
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
