{{-- Hero copy. $onDark: on the cover photo or the green band (white text) vs. on a light background. --}}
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
            'mt-8 inline-flex min-h-12 items-center gap-2 rounded-2xl bg-gold px-6 py-3 font-semibold text-on-gold shadow-sm transition-colors duration-150 hover:bg-gold-hover',
            'focus-visible:outline-white' => $onDark,
        ])>{{ __('See our campaigns') }}<x-icon name="chevron-down" class="size-5" /></a>
    @endif
</div>
