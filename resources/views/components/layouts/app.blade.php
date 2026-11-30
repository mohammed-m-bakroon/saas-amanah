@props(['title' => null])
@php
    $locale = app()->getLocale();
    $currentTenant = app(\App\Domain\Tenancy\TenantManager::class)->current();
    $brand = $currentTenant?->name ?? config('app.name');
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ \App\Support\Locale::direction($locale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' · ' : '' }}{{ $brand }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=ibm-plex-sans-arabic:400,500,600,700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- Charity branding (FR-03) on a charity's subdomain; Amanah's own colors on the platform domain.
         Tenant::primaryColor() only ever returns #rrggbb. --}}
    <style>
        :root {
            --brand-primary: {{ $currentTenant?->primaryColor() ?? 'var(--color-primary)' }};
            --brand-secondary: {{ $currentTenant?->secondaryColor() ?? 'var(--color-primary)' }};
        }
    </style>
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
    <a href="#main" class="sr-only rounded-md bg-primary px-4 py-2 font-semibold text-on-primary focus:not-sr-only focus:absolute focus:start-4 focus:top-4 focus:z-50">
        {{ __('Skip to content') }}
    </a>

    <header class="border-b-4 border-[var(--brand-secondary)] bg-card">
        <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3">
            <a href="{{ $currentTenant ? $currentTenant->url() : route('home') }}" class="flex min-h-11 items-center gap-3 text-lg font-bold text-[var(--brand-primary)]">
                @if ($currentTenant?->logoUrl())
                    <img src="{{ $currentTenant->logoUrl() }}" alt="" class="h-9 w-auto">
                @endif
                {{ $brand }}
            </a>

            <nav class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm" aria-label="{{ __('Account') }}">
                @foreach (\App\Support\Locale::supported() as $code => $nativeName)
                    @if ($code !== $locale)
                        <a href="{{ route('locale.switch', $code) }}" lang="{{ $code }}" class="inline-flex min-h-11 items-center text-muted-foreground hover:text-foreground">{{ $nativeName }}</a>
                    @endif
                @endforeach

                @auth
                    {{-- FR-05: tenant switcher, only for people in more than one charity. --}}
                    @php($myCharities = auth()->user()->tenants()->orderBy('name')->get())
                    @if ($myCharities->count() > 1)
                        <details class="relative">
                            <summary class="inline-flex min-h-11 list-none items-center gap-1 text-muted-foreground hover:text-foreground [&::-webkit-details-marker]:hidden">
                                {{ __('Switch charity') }}
                                <svg class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                                </svg>
                            </summary>
                            <ul class="absolute end-0 z-40 mt-2 w-56 rounded-md border border-border bg-card py-1 shadow-lg">
                                @foreach ($myCharities as $charity)
                                    <li>
                                        <a href="{{ $charity->url('dashboard') }}"
                                            @if ($currentTenant?->is($charity)) aria-current="page" @endif
                                            @class([
                                                'block px-4 py-3 hover:bg-muted',
                                                'font-semibold text-[var(--brand-primary)]' => $currentTenant?->is($charity),
                                            ])>{{ $charity->name }}</a>
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    @endif

                    <span class="text-muted-foreground">{{ auth()->user()->name }}</span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="inline-flex min-h-11 items-center text-muted-foreground hover:text-foreground">{{ __('Log out') }}</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center text-muted-foreground hover:text-foreground">{{ __('Log in') }}</a>
                @endauth
            </nav>
        </div>
    </header>

    <main id="main" tabindex="-1" class="mx-auto max-w-5xl px-4 py-10 focus:outline-none">
        {{ $slot }}
    </main>
</body>
</html>
