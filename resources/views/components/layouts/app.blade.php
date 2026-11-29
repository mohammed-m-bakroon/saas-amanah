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
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- Charity branding (FR-03). Tenant::primaryColor() only ever returns #rrggbb. --}}
    <style>
        :root {
            --brand-primary: {{ $currentTenant?->primaryColor() ?? \App\Domain\Tenancy\Models\Tenant::DEFAULT_PRIMARY_COLOR }};
            --brand-secondary: {{ $currentTenant?->secondaryColor() ?? \App\Domain\Tenancy\Models\Tenant::DEFAULT_SECONDARY_COLOR }};
        }
    </style>
</head>
<body class="min-h-screen bg-gray-50 text-gray-900 antialiased"
    data-debug="{{ config('app.debug') ? '1' : '0' }}"
    data-error-messages="{{ json_encode([
        403 => __('You do not have permission to do that.'),
        404 => __('This page is no longer available. Please refresh it.'),
        429 => __('Too many requests. Please wait a moment and try again.'),
        'default' => __('Something went wrong. Please try again.'),
        'close' => __('Close'),
    ], JSON_UNESCAPED_UNICODE) }}">
    <header class="border-b-4 border-[var(--brand-secondary)] bg-white">
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-4 px-4 py-3">
            <a href="{{ $currentTenant ? $currentTenant->url() : route('home') }}" class="flex items-center gap-3 text-lg font-bold text-[var(--brand-primary)]">
                @if ($currentTenant?->logoUrl())
                    <img src="{{ $currentTenant->logoUrl() }}" alt="" class="h-9 w-auto">
                @endif
                {{ $brand }}
            </a>

            <nav class="flex items-center gap-4 text-sm">
                @foreach (\App\Support\Locale::supported() as $code => $nativeName)
                    @if ($code !== $locale)
                        <a href="{{ route('locale.switch', $code) }}" lang="{{ $code }}" class="text-gray-600 hover:text-gray-900">{{ $nativeName }}</a>
                    @endif
                @endforeach

                @auth
                    {{-- FR-05: tenant switcher, only for people in more than one charity. --}}
                    @php($myCharities = auth()->user()->tenants()->orderBy('name')->get())
                    @if ($myCharities->count() > 1)
                        <details class="relative">
                            <summary class="cursor-pointer list-none text-gray-600 hover:text-gray-900">{{ __('Switch charity') }} ▾</summary>
                            <ul class="absolute end-0 z-40 mt-2 w-56 rounded-md border border-gray-200 bg-white py-1 shadow-lg">
                                @foreach ($myCharities as $charity)
                                    <li>
                                        <a href="{{ $charity->url('dashboard') }}"
                                            @if ($currentTenant?->is($charity)) aria-current="page" @endif
                                            @class([
                                                'block px-4 py-2 hover:bg-gray-50',
                                                'font-semibold text-[var(--brand-primary)]' => $currentTenant?->is($charity),
                                            ])>{{ $charity->name }}</a>
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    @endif

                    <span class="text-gray-600">{{ auth()->user()->name }}</span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="text-gray-600 hover:text-gray-900">{{ __('Log out') }}</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="text-gray-600 hover:text-gray-900">{{ __('Log in') }}</a>
                @endauth
            </nav>
        </div>
    </header>

    <main class="mx-auto max-w-5xl px-4 py-10">
        {{ $slot }}
    </main>
</body>
</html>
