@props(['title' => null])
@php
    /*
     * FR-24: the Super Admin panel shell (central domain), v4: the same structure as the charity
     * dashboard — fixed white sidebar, sticky top bar, cards — with Amanah's own colors and a
     * "Platform admin" mark so it is never mistaken for a charity.
     */
    $locale = app()->getLocale();
    $user = auth()->user();
    $initials = collect(preg_split('/\s+/u', trim($user->name)) ?: [])->filter()->take(2)
        ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');

    $groups = [
        __('Platform') => [
            ['url' => route('admin.overview'), 'active' => request()->routeIs('admin.overview'), 'icon' => 'home', 'label' => __('Overview')],
            ['url' => route('admin.charities'), 'active' => request()->routeIs('admin.charities*'), 'icon' => 'building', 'label' => __('Charities')],
            ['url' => route('admin.donations'), 'active' => request()->routeIs('admin.donations'), 'icon' => 'heart', 'label' => __('Donations')],
        ],
        __('Operations') => [
            ['url' => route('admin.health'), 'active' => request()->routeIs('admin.health'), 'icon' => 'heart-pulse', 'label' => __('System health')],
            ['url' => route('admin.activity'), 'active' => request()->routeIs('admin.activity'), 'icon' => 'clock', 'label' => __('Admin activity')],
            // Horizon's own dashboard (NFR-09), Super Admins only.
            ['url' => route('horizon.index'), 'active' => false, 'icon' => 'arrow-path', 'label' => __('Queue dashboard')],
        ],
    ];

    // Soft look, same as the charity dashboard shell.
    $navLink = 'relative flex min-h-11 items-center gap-3 rounded-xl px-3 py-2 text-sm transition-colors duration-150';
    $navActive = 'bg-primary/10 font-semibold text-primary-hover before:absolute before:inset-y-2 before:-start-3 before:w-1 before:rounded-e-full before:bg-primary';
    $iconButton = 'inline-flex size-11 shrink-0 items-center justify-center rounded-full text-muted-foreground transition-colors duration-150 hover:bg-muted hover:text-foreground';
    $menuItem = 'flex min-h-11 w-full items-center gap-3 px-4 text-sm text-foreground transition-colors duration-150 hover:bg-muted';
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ \App\Support\Locale::direction($locale) }}">
<head>
    @include('partials.theme-script')
    @include('partials.head', ['pageTitle' => ($title ? $title.' · ' : '').__('Amanah admin')])
    <meta name="robots" content="noindex">
</head>
<body class="min-h-screen bg-canvas text-base leading-relaxed text-foreground antialiased"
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

    <div data-sidebar-backdrop hidden class="fixed inset-0 z-30 bg-foreground/40 lg:hidden"></div>

    <aside id="sidebar" data-sidebar aria-label="{{ __('Admin menu') }}"
        class="fixed inset-y-0 start-0 z-40 flex w-64 flex-col border-e border-border/60 bg-card transition-transform duration-200
               max-lg:invisible max-lg:shadow-xl max-lg:ltr:-translate-x-full max-lg:rtl:translate-x-full
               max-lg:data-[open]:visible max-lg:data-[open]:translate-x-0">
        <div class="flex h-16 shrink-0 items-center gap-3 border-b border-border/60 px-4">
            <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-primary to-primary-hover text-on-primary shadow-sm" aria-hidden="true">
                <x-icon name="shield" class="size-5" />
            </span>
            <div class="min-w-0 flex-1 leading-tight">
                <p class="truncate font-semibold text-foreground">{{ config('app.name') }}</p>
                <p class="truncate text-xs font-medium text-primary-hover">{{ __('Platform admin') }}</p>
            </div>
            <button type="button" data-sidebar-close class="{{ $iconButton }} lg:hidden" aria-label="{{ __('Close menu') }}">
                <x-icon name="close" />
            </button>
        </div>

        <nav aria-label="{{ __('Admin menu') }}" class="flex-1 space-y-6 overflow-y-auto px-3 py-5">
            @foreach ($groups as $groupLabel => $items)
                <div>
                    <p class="px-3 pb-2 text-xs font-semibold uppercase tracking-wide text-muted-foreground" id="admin-nav-{{ $loop->index }}">{{ $groupLabel }}</p>
                    <ul class="space-y-0.5" aria-labelledby="admin-nav-{{ $loop->index }}">
                        @foreach ($items as $item)
                            <li>
                                <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif @class([
                                    $navLink,
                                    $navActive => $item['active'],
                                    'font-medium text-muted-foreground hover:bg-muted hover:text-foreground' => ! $item['active'],
                                ])>
                                    <x-icon :name="$item['icon']" class="size-5" />
                                    {{ $item['label'] }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </nav>

        <div class="shrink-0 border-t border-border/60 p-3">
            <div class="flex items-center gap-3 rounded-xl bg-muted p-3">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-bold text-on-primary" aria-hidden="true">{{ $initials }}</span>
                <div class="min-w-0 leading-tight">
                    <p class="truncate text-sm font-semibold text-foreground">{{ $user->name }}</p>
                    <p class="truncate text-xs text-muted-foreground" dir="ltr">{{ $user->email }}</p>
                </div>
            </div>
        </div>
    </aside>

    <div class="lg:ps-64">
        <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-border/60 bg-card/90 px-4 backdrop-blur sm:px-6 lg:px-8">
            <button type="button" data-sidebar-open aria-controls="sidebar" aria-expanded="false"
                class="{{ $iconButton }} -ms-2 text-foreground lg:hidden" aria-label="{{ __('Open menu') }}">
                <x-icon name="menu" class="size-6" />
            </button>

            <form method="GET" action="{{ route('admin.charities') }}" role="search" class="relative w-full max-w-sm">
                <label for="admin-search" class="sr-only">{{ __('Search charities') }}</label>
                <x-icon name="search" class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                <input id="admin-search" type="search" name="search" value="{{ request()->routeIs('admin.charities') ? request('search') : '' }}"
                    placeholder="{{ __('Name, subdomain or member email…') }}" autocomplete="off"
                    class="block min-h-10 w-full rounded-full border border-transparent bg-muted pe-4 ps-9 text-sm text-foreground placeholder:text-muted-foreground focus:border-input focus:bg-card">
            </form>

            <div class="ms-auto flex shrink-0 items-center gap-1">
                <x-theme-toggle />
                @foreach (\App\Support\Locale::supported() as $code => $nativeName)
                    @if ($code !== $locale)
                        <a href="{{ route('locale.switch', $code) }}" lang="{{ $code }}"
                            class="inline-flex min-h-10 items-center gap-2 rounded-full px-3 text-sm font-medium text-muted-foreground transition-colors duration-150 hover:bg-muted hover:text-foreground">
                            <x-icon name="globe" class="size-4" /><span class="hidden sm:inline">{{ $nativeName }}</span>
                        </a>
                    @endif
                @endforeach

                <details class="relative">
                    <summary class="flex min-h-11 list-none items-center gap-2 rounded-full px-2 transition-colors duration-150 hover:bg-muted [&::-webkit-details-marker]:hidden"
                        aria-label="{{ __('Account menu') }}">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-sm font-bold text-primary-hover" aria-hidden="true">{{ $initials }}</span>
                        <span class="hidden min-w-0 text-start leading-tight md:block">
                            <span class="block max-w-40 truncate text-sm font-semibold text-foreground">{{ $user->name }}</span>
                            <span class="block text-xs text-muted-foreground">{{ __('Super Admin') }}</span>
                        </span>
                        <x-icon name="chevron-down" class="hidden size-4 text-muted-foreground md:block" />
                    </summary>
                    <div class="absolute end-0 z-40 mt-2 w-60 overflow-hidden rounded-2xl border border-border/60 bg-card py-1 shadow-soft">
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
            {{ $slot }}
        </main>
    </div>
</body>
</html>
