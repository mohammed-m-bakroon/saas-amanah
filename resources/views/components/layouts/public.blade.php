@props(['title' => null, 'description' => null])
@php
    $locale = app()->getLocale();
    $currentTenant = app(\App\Domain\Tenancy\TenantManager::class)->current() ?? abort(404);
@endphp
{{--
    Public site of a charity (donors, no login). The charity's own colors lead here;
    text on the brand band uses --brand-on-primary, which is computed for contrast.
--}}
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ \App\Support\Locale::direction($locale) }}">
<head>
    @include('partials.head', [
        'pageTitle' => ($title ? $title.' · ' : '').$currentTenant->name,
        'metaDescription' => $description,
    ])
</head>
<body class="flex min-h-screen flex-col bg-background text-base leading-relaxed text-foreground antialiased">
    <a href="#main" class="sr-only rounded-md bg-card px-4 py-2 font-semibold text-foreground focus:not-sr-only focus:absolute focus:start-4 focus:top-4 focus:z-50">
        {{ __('Skip to content') }}
    </a>

    <header class="border-b-4 border-[var(--brand-secondary)] bg-[var(--brand-primary)] text-[var(--brand-on-primary)]">
        <div class="mx-auto max-w-5xl px-4">
            <nav class="flex justify-end gap-4 pt-3 text-sm" aria-label="{{ __('Language') }}">
                @foreach (\App\Support\Locale::supported() as $code => $nativeName)
                    @if ($code !== $locale)
                        <a href="{{ route('locale.switch', $code) }}" lang="{{ $code }}" class="inline-flex min-h-11 items-center font-medium underline underline-offset-4 focus-visible:outline-[var(--brand-on-primary)]">{{ $nativeName }}</a>
                    @endif
                @endforeach
            </nav>

            <div class="flex flex-col items-start gap-5 pb-10 pt-4 sm:flex-row sm:items-center sm:gap-6 sm:pb-12">
                @if ($currentTenant->logoUrl())
                    {{-- White tile: a logo with dark or colored marks stays visible on any brand color. --}}
                    <span class="flex size-20 shrink-0 items-center justify-center rounded-2xl bg-white p-2 shadow-sm ring-1 ring-black/5 sm:size-24">
                        <img src="{{ $currentTenant->logoUrl() }}" alt="" width="96" height="96" class="max-h-full w-auto object-contain">
                    </span>
                @endif
                <div>
                    <p class="text-3xl font-bold leading-tight sm:text-4xl">{{ $currentTenant->name }}</p>
                    @isset($tagline)
                        <p class="mt-2 text-lg opacity-90">{{ $tagline }}</p>
                    @endisset
                </div>
            </div>
        </div>
    </header>

    <main id="main" tabindex="-1" class="mx-auto w-full max-w-5xl flex-1 px-4 py-10 focus:outline-none">
        {{ $slot }}
    </main>

    <footer class="border-t border-border bg-card">
        <p class="mx-auto max-w-5xl px-4 py-6 text-sm text-muted-foreground">
            {{ __('Donations for :charity are run on :platform.', ['charity' => $currentTenant->name, 'platform' => config('app.name')]) }}
        </p>
    </footer>
</body>
</html>
