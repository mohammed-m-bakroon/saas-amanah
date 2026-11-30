{{-- Hero copy. $onDark: on the cover photo (white text) vs. on the brand color (--brand-on-primary). --}}
<div class="max-w-3xl">
    <h1 class="text-4xl font-bold leading-tight sm:text-5xl sm:leading-tight">{{ $headline !== '' ? $headline : $tenant->name }}</h1>
    @if ($intro !== '')
        <p class="mt-4 max-w-2xl text-lg leading-relaxed opacity-90 sm:text-xl">{{ $intro }}</p>
    @elseif ($campaigns->isNotEmpty())
        <p class="mt-4 text-lg opacity-90">{{ $campaignCount }}</p>
    @endif

    @if ($showCampaignsLink)
        <a href="#campaigns" @class([
            'mt-8 inline-flex min-h-12 items-center rounded-md px-6 py-3 font-semibold transition-opacity duration-150 hover:opacity-90',
            'bg-white text-foreground focus-visible:outline-white' => $onDark,
            'bg-[var(--brand-on-primary)] text-[var(--brand-primary)] focus-visible:outline-[var(--brand-on-primary)]' => ! $onDark,
        ])>{{ __('See our campaigns') }}</a>
    @endif
</div>
