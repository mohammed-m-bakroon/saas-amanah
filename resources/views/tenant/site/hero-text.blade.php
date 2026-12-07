{{-- Hero copy. $onDark: on the cover photo (white text) vs. on the light band (normal text). --}}
<div class="max-w-3xl">
    <h1 @class([
        'text-4xl font-bold leading-tight sm:text-5xl sm:leading-tight',
        'text-foreground' => ! $onDark,
    ])>{{ $headline !== '' ? $headline : $tenant->name }}</h1>
    @if ($intro !== '')
        <p @class(['mt-4 max-w-2xl text-lg leading-relaxed sm:text-xl', 'opacity-90' => $onDark, 'text-muted-foreground' => ! $onDark])>{{ $intro }}</p>
    @elseif ($campaigns->isNotEmpty())
        <p @class(['mt-4 text-lg', 'opacity-90' => $onDark, 'text-muted-foreground' => ! $onDark])>{{ $campaignCount }}</p>
    @endif

    @if ($showCampaignsLink)
        <a href="#campaigns" @class([
            'mt-8 inline-flex min-h-12 items-center gap-2 rounded-2xl px-6 py-3 font-semibold transition-opacity duration-150 hover:opacity-90',
            'bg-white text-foreground focus-visible:outline-white' => $onDark,
            'bg-[var(--brand-primary)] text-[var(--brand-on-primary)]' => ! $onDark,
        ])>{{ __('See our campaigns') }}<x-icon name="chevron-down" class="size-5" /></a>
    @endif
</div>
