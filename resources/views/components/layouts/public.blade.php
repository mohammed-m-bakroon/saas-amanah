@props(['title' => null, 'description' => null])
@php
    $locale = app()->getLocale();
    $currentTenant = app(\App\Domain\Tenancy\TenantManager::class)->current() ?? abort(404);
@endphp
{{--
    Public site of a charity (donors, no login). The charity's own colors lead here;
    text on the brand color uses --brand-on-primary, which is computed for contrast.
    Pages may pass a `hero` slot that sits right under the top bar.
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

    {{-- The accent line closes the brand block: under the hero when there is one, else under the top bar. --}}
    <header @class([
        'bg-[var(--brand-primary)] text-[var(--brand-on-primary)]',
        'border-b-4 border-[var(--brand-secondary)]' => ! isset($hero),
    ])>
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-2">
            <a href="{{ $currentTenant->url() }}" class="flex min-h-12 min-w-0 items-center gap-3 font-bold focus-visible:outline-[var(--brand-on-primary)]">
                @if ($currentTenant->logoUrl())
                    {{-- White tile: a logo with dark or colored marks stays visible on any brand color. --}}
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-white p-1">
                        <img src="{{ $currentTenant->logoUrl() }}" alt="" width="40" height="40" class="max-h-full w-auto object-contain">
                    </span>
                @endif
                <span class="truncate text-lg">{{ $currentTenant->name }}</span>
            </a>

            <nav class="flex shrink-0 gap-4 text-sm" aria-label="{{ __('Language') }}">
                @foreach (\App\Support\Locale::supported() as $code => $nativeName)
                    @if ($code !== $locale)
                        <a href="{{ route('locale.switch', $code) }}" lang="{{ $code }}" class="inline-flex min-h-11 items-center font-medium underline underline-offset-4 focus-visible:outline-[var(--brand-on-primary)]">{{ $nativeName }}</a>
                    @endif
                @endforeach
            </nav>
        </div>
    </header>

    {{ $hero ?? '' }}

    <main id="main" tabindex="-1" class="mx-auto w-full max-w-6xl flex-1 px-4 py-14 focus:outline-none">
        {{ $slot }}
    </main>

    <footer class="border-t border-border bg-card">
        <p class="mx-auto max-w-6xl px-4 py-6 text-sm text-muted-foreground">
            {{ __('Donations for :charity are run on :platform.', ['charity' => $currentTenant->name, 'platform' => config('app.name')]) }}
        </p>
    </footer>
</body>
</html>
