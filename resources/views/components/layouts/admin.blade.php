@props(['title' => null])
@php
    // FR-24: the Super Admin panel shell (central domain). Amanah's own colors, not a charity's.
    $locale = app()->getLocale();
    $user = auth()->user();
    $links = [
        ['route' => 'admin.overview', 'active' => 'admin.overview', 'icon' => 'home', 'label' => __('Overview')],
        ['route' => 'admin.charities', 'active' => 'admin.charities*', 'icon' => 'building', 'label' => __('Charities')],
    ];
    $navLink = 'inline-flex min-h-11 items-center gap-2 rounded-xl px-3 text-sm font-medium transition-colors duration-150';
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ \App\Support\Locale::direction($locale) }}">
<head>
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

    <div class="sticky top-0 z-20 bg-canvas px-4 pt-4">
        <header class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-4 gap-y-2 rounded-2xl bg-card px-3 py-2 shadow-sm ring-1 ring-foreground/5 sm:px-4">
            <a href="{{ route('admin.overview') }}" class="flex min-h-11 items-center gap-2 font-bold text-primary-hover">
                <span class="flex size-9 items-center justify-center rounded-lg bg-primary text-on-primary" aria-hidden="true"><x-icon name="shield" class="size-5" /></span>
                {{ __('Amanah admin') }}
            </a>

            <nav aria-label="{{ __('Admin menu') }}" class="order-last flex w-full gap-1 sm:order-none sm:w-auto">
                @foreach ($links as $link)
                    @php($active = request()->routeIs($link['active']))
                    <a href="{{ route($link['route']) }}" @if ($active) aria-current="page" @endif @class([
                        $navLink,
                        'bg-primary/10 font-semibold text-primary-hover' => $active,
                        'text-muted-foreground hover:bg-canvas hover:text-foreground' => ! $active,
                    ])>
                        <x-icon :name="$link['icon']" class="size-5" />{{ $link['label'] }}
                    </a>
                @endforeach
            </nav>

            <div class="ms-auto flex items-center gap-1 sm:gap-2">
                @foreach (\App\Support\Locale::supported() as $code => $nativeName)
                    @if ($code !== $locale)
                        <a href="{{ route('locale.switch', $code) }}" lang="{{ $code }}" class="{{ $navLink }} text-muted-foreground hover:bg-canvas hover:text-foreground">
                            <x-icon name="globe" class="size-4" />{{ $nativeName }}
                        </a>
                    @endif
                @endforeach
                <span class="hidden max-w-40 truncate px-2 text-sm text-muted-foreground md:inline">{{ $user->name }}</span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="{{ $navLink }} text-muted-foreground hover:bg-canvas hover:text-foreground">
                        <x-icon name="logout" class="size-5 rtl:-scale-x-100" /><span class="sr-only sm:not-sr-only">{{ __('Log out') }}</span>
                    </button>
                </form>
            </div>
        </header>
    </div>

    <main id="main" tabindex="-1" class="mx-auto max-w-7xl px-4 py-6 focus:outline-none">
        {{ $slot }}
    </main>
</body>
</html>
