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
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,600,700|cairo:400,600,700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-background px-4 leading-relaxed text-foreground antialiased">
    <main class="max-w-md text-center">
        <p class="text-6xl font-bold text-primary-ink" dir="ltr">{{ $code }}</p>
        <h1 class="mt-4 text-2xl font-bold">{{ __($title) }}</h1>
        <p class="mt-2 text-muted-foreground">{{ __($message) }}</p>
        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <a href="javascript:history.back()" class="inline-flex min-h-11 items-center rounded-md border border-input bg-card px-4 py-2 font-semibold text-foreground transition-colors duration-150 hover:bg-muted">{{ __('Go back') }}</a>
            <a href="{{ config('app.url') }}" class="inline-flex min-h-11 items-center rounded-full bg-primary px-4 py-2 font-semibold text-on-primary transition-colors duration-150 hover:bg-primary-hover">{{ __('Home') }}</a>
        </div>
    </main>
</body>
</html>
