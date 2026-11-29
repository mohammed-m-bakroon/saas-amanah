{{--
    Standalone on purpose: error pages must render even when the database,
    the tenant or the session are what failed, so no auth()/TenantManager here.
--}}
@props(['code', 'title', 'message'])
@php
    $sessionLocale = request()->hasSession() ? request()->session()->get('locale') : null;
    $locale = \App\Support\Locale::isSupported($sessionLocale) ? $sessionLocale : app()->getLocale();
    app()->setLocale($locale);
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ \App\Support\Locale::direction($locale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $code }} · {{ __($title) }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-gray-50 px-4 text-gray-900 antialiased">
    <main class="max-w-md text-center">
        <p class="text-6xl font-bold text-emerald-700" dir="ltr">{{ $code }}</p>
        <h1 class="mt-4 text-2xl font-bold">{{ __($title) }}</h1>
        <p class="mt-2 text-gray-600">{{ __($message) }}</p>
        <div class="mt-8 flex justify-center gap-3">
            <a href="javascript:history.back()" class="rounded-md border border-gray-300 bg-white px-4 py-2 font-medium text-gray-800 hover:bg-gray-50">{{ __('Go back') }}</a>
            <a href="{{ config('app.url') }}" class="rounded-md bg-emerald-700 px-4 py-2 font-semibold text-white hover:bg-emerald-800">{{ __('Home') }}</a>
        </div>
    </main>
</body>
</html>
