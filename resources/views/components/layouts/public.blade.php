@props(['title' => null, 'description' => null, 'nav' => [], 'image' => null, 'type' => 'website', 'schema' => null])
@php
    $locale = app()->getLocale();
    $currentTenant = app(\App\Domain\Tenancy\TenantManager::class)->current() ?? abort(404);
@endphp
{{--
    Public site of a charity (donors, no login), soft look: the same clean structure for every charity — a
    white top bar, the page on a light grey canvas with white rounded cards, a footer. The charity's own color
    is an accent only (buttons, progress, tints); text on it uses --brand-on-primary, computed for contrast.
    Pages may pass a `hero` slot (under the top bar), `nav` = [#anchor => label] for the top bar's section
    links, a `bottomBar` slot (fixed to the bottom on phones), and for link previews / Google an `image`
    (absolute URL; the charity logo by default), a `type` (Open Graph) and a JSON-LD `schema` array.
--}}
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ \App\Support\Locale::direction($locale) }}">
<head>
    @include('partials.head', [
        'pageTitle' => ($title ? $title.' · ' : '').$currentTenant->name,
        'metaDescription' => $description,
        // Link previews + Google: the page URL without the query string, the page's photo (or the logo).
        'share' => [
            'url' => url()->current(),
            'image' => $image ?? $currentTenant->logoUrl(),
            'type' => $type,
            'schema' => $schema,
        ],
    ])
</head>
<body class="flex min-h-screen flex-col bg-canvas text-base leading-relaxed text-foreground antialiased">
    <a href="#main" class="sr-only rounded-md bg-card px-4 py-2 font-semibold text-foreground focus:not-sr-only focus:absolute focus:start-4 focus:top-4 focus:z-50">
        {{ __('Skip to content') }}
    </a>

    <header class="sticky top-0 z-30 border-b border-border/60 bg-card/90 backdrop-blur">
        <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4">
            <a href="{{ $currentTenant->url() }}" class="flex min-h-11 min-w-0 items-center gap-3 font-semibold text-foreground">
                @if ($currentTenant->logoUrl())
                    <img src="{{ $currentTenant->logoUrl() }}" alt="" width="40" height="40" class="size-10 shrink-0 rounded-xl border border-border/60 bg-white object-contain p-0.5">
                @else
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[var(--brand-primary)] font-bold text-[var(--brand-on-primary)]" aria-hidden="true">{{ mb_substr($currentTenant->name, 0, 1) }}</span>
                @endif
                <span class="truncate text-lg">{{ $currentTenant->name }}</span>
            </a>

            <div class="flex shrink-0 items-center gap-1 sm:gap-2">
                @if ($nav !== [])
                    <nav class="hidden items-center gap-1 md:flex" aria-label="{{ __('Sections') }}">
                        @foreach ($nav as $anchor => $label)
                            <a href="{{ $anchor }}" class="inline-flex min-h-11 items-center rounded-full px-3 text-sm font-medium text-muted-foreground transition-colors duration-150 hover:bg-muted hover:text-foreground">{{ $label }}</a>
                        @endforeach
                    </nav>
                @endif
                <nav aria-label="{{ __('Language') }}">
                    @foreach (\App\Support\Locale::supported() as $code => $nativeName)
                        @if ($code !== $locale)
                            <a href="{{ route('locale.switch', $code) }}" lang="{{ $code }}"
                                class="inline-flex min-h-11 items-center gap-2 rounded-full px-3 text-sm font-medium text-muted-foreground transition-colors duration-150 hover:bg-muted hover:text-foreground">
                                <x-icon name="globe" class="size-4" />{{ $nativeName }}
                            </a>
                        @endif
                    @endforeach
                </nav>
            </div>
        </div>
    </header>

    {{ $hero ?? '' }}

    <main id="main" tabindex="-1" class="mx-auto w-full max-w-6xl flex-1 px-4 py-12 focus:outline-none sm:py-16">
        {{ $slot }}
    </main>

    @isset($bottomBar)
        {{-- Phones only: a bar fixed to the bottom (e.g. the campaign's Donate button); the spacer keeps the footer visible. --}}
        <div class="h-24 lg:hidden" aria-hidden="true"></div>
        <div class="fixed inset-x-0 bottom-0 z-30 border-t border-border/60 bg-card/95 px-4 py-3 shadow-soft backdrop-blur lg:hidden">
            {{ $bottomBar }}
        </div>
    @endisset

    <footer class="border-t border-border/60 bg-card">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-4 py-8">
            <div class="flex items-center gap-3">
                <span class="h-8 w-1 rounded-full bg-[var(--brand-primary)]" aria-hidden="true"></span>
                <div>
                    <p class="font-semibold text-foreground">{{ $currentTenant->name }}</p>
                    <p class="text-sm text-muted-foreground">{{ __('Donations for :charity are run on :platform.', ['charity' => $currentTenant->name, 'platform' => config('app.name')]) }}</p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
                <nav aria-label="{{ __('Site information') }}">
                    <ul class="flex flex-wrap items-center gap-x-1 text-sm">
                        <li><a href="{{ $currentTenant->url() }}#faq" class="inline-flex min-h-11 items-center rounded-full px-3 text-muted-foreground hover:bg-muted hover:text-foreground">{{ __('Questions') }}</a></li>
                        <li><a href="{{ route('tenant.privacy') }}" class="inline-flex min-h-11 items-center rounded-full px-3 text-muted-foreground hover:bg-muted hover:text-foreground">{{ __('Privacy policy') }}</a></li>
                        <li><a href="{{ route('tenant.terms') }}" class="inline-flex min-h-11 items-center rounded-full px-3 text-muted-foreground hover:bg-muted hover:text-foreground">{{ __('Terms of giving') }}</a></li>
                    </ul>
                </nav>
                <p class="flex items-center gap-2 text-sm text-muted-foreground">
                    <x-icon name="shield" class="size-4" />{{ __('Secure payments by Stripe') }}
                </p>
            </div>
        </div>
    </footer>
</body>
</html>
