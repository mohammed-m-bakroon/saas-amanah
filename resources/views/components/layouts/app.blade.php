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
</head>
<body class="min-h-screen bg-gray-50 text-gray-900 antialiased">
    <header class="border-b border-gray-200 bg-white">
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-4 px-4 py-3">
            <a href="{{ $currentTenant ? $currentTenant->url() : route('home') }}" class="text-lg font-bold text-emerald-800">
                {{ $brand }}
            </a>

            <nav class="flex items-center gap-4 text-sm">
                @foreach (\App\Support\Locale::supported() as $code => $nativeName)
                    @if ($code !== $locale)
                        <a href="{{ route('locale.switch', $code) }}" lang="{{ $code }}" class="text-gray-600 hover:text-gray-900">{{ $nativeName }}</a>
                    @endif
                @endforeach

                @auth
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
