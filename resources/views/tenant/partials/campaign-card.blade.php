@php($facts = \App\Domain\Campaigns\CampaignSummary::for($campaign, $tenant))
{{-- One open campaign in the list: photo first with how far it got, then the story and the gold action. --}}
<li class="flex flex-col overflow-hidden rounded-3xl border border-border/60 bg-card shadow-soft">
    <div class="relative">
        @if ($campaign->imageUrl())
            <img src="{{ $campaign->imageUrl() }}" alt="" width="640" height="360" loading="lazy" decoding="async" class="aspect-video w-full bg-muted object-cover">
        @else
            <div class="site-pattern flex aspect-video w-full items-center justify-center bg-site-deep text-white/80" aria-hidden="true">
                <x-icon name="heart" class="size-10" />
            </div>
        @endif
        <span class="absolute start-3 top-3 rounded-full bg-card/95 px-3 py-1 text-sm font-bold text-site shadow-sm">{{ $facts['funded'] }}</span>
    </div>
    <div class="flex flex-1 flex-col p-5">
        <h3 id="campaign-{{ $campaign->id }}" class="text-lg font-bold leading-snug text-foreground">
            <a href="{{ $facts['url'] }}" class="hover:underline">{{ $campaign->title }}</a>
        </h3>
        <p class="mt-2 text-sm text-muted-foreground">{{ \Illuminate\Support\Str::limit($campaign->description, 140) }}</p>
        <div class="mt-auto pt-5">
            <x-progress-bar fill="bg-site" :value="$facts['percent']" :label="__('Donations raised')" />
            <p class="mt-2 text-sm text-foreground">
                <span class="font-bold">{{ $facts['raised'] }}</span>
                <span class="text-muted-foreground">{{ __('raised of :goal', ['goal' => $facts['goal']]) }}</span>
            </p>
            @if ($campaign->ends_at)
                <p class="mt-1 flex flex-wrap justify-between gap-x-3 text-sm text-muted-foreground">
                    <span>{{ __('Ends on :date', ['date' => $campaign->ends_at->translatedFormat('j F Y')]) }}</span>
                    @if ($facts['time'])<span class="font-semibold text-site">{{ $facts['time'] }}</span>@endif
                </p>
            @endif
            <a href="{{ $facts['url'] }}" aria-describedby="campaign-{{ $campaign->id }}"
                class="mt-4 flex min-h-12 w-full items-center justify-center rounded-full bg-gold px-4 py-2 font-bold text-on-gold transition-colors duration-150 hover:bg-gold-hover">
                {{ $facts['action'] }}
            </a>
        </div>
    </div>
</li>
