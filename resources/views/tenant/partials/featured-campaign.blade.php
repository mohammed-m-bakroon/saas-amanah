@php($facts = \App\Domain\Campaigns\CampaignSummary::for($campaign, $tenant))
{{-- The hero's card: the newest open campaign, floating on the photo / green band. --}}
<article aria-labelledby="featured-campaign" class="overflow-hidden rounded-3xl bg-card text-foreground shadow-2xl ring-1 ring-black/5">
    @if ($campaign->imageUrl())
        <img src="{{ $campaign->imageUrl() }}" alt="" width="800" height="450" decoding="async" class="aspect-video w-full bg-muted object-cover">
    @endif
    <div class="p-6">
        <p class="text-sm font-semibold text-site">{{ __('Newest campaign') }}</p>
        <h2 id="featured-campaign" class="mt-1 text-xl font-bold leading-snug">
            <a href="{{ $facts['url'] }}" class="hover:underline">{{ $campaign->title }}</a>
        </h2>
        <p class="mt-4 text-2xl font-bold">{{ $facts['raised'] }}</p>
        <p class="text-sm text-muted-foreground">{{ __('raised of :goal', ['goal' => $facts['goal']]) }}</p>
        <x-progress-bar class="mt-3 h-2.5" fill="bg-site" :value="$facts['percent']" :label="__('Donations raised')" />
        <p class="mt-2 flex justify-between gap-3 text-sm">
            <span class="font-semibold">{{ $facts['funded'] }}</span>
            @if ($facts['time'])<span class="text-muted-foreground">{{ $facts['time'] }}</span>@endif
        </p>
        <a href="{{ $facts['url'] }}" aria-describedby="featured-campaign"
            class="mt-5 flex min-h-12 w-full items-center justify-center rounded-full bg-gold px-6 py-3 text-lg font-bold text-on-gold shadow-sm transition-colors duration-150 hover:bg-gold-hover">
            {{ $facts['action'] }}
        </a>
    </div>
</article>
