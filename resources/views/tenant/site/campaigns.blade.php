@php
    use App\Support\Money;
    use Illuminate\Support\Number;
    use Illuminate\Support\Str;

    $locale = app()->getLocale();
    $featured = $campaigns->first();
    $others = $campaigns->slice(1);
    $details = fn ($campaign, bool $isFeatured): array => [
        'percent' => $campaign->progressPercent(),
        'percentText' => Number::percentage($campaign->progressPercent(), locale: $locale),
        'raised' => Money::format($campaign->raised_amount, $campaign->currency),
        'goal' => Money::format($campaign->goal_amount, $campaign->currency),
        'excerpt' => Str::limit($campaign->description, $isFeatured ? 280 : 140),
        'url' => route('tenant.donate', $campaign),
    ];
    $donateLabel = $tenant->acceptsDonations() ? __('Donate') : __('View campaign');
@endphp
<section id="campaigns" aria-labelledby="campaigns-heading" class="scroll-mt-24">
    <h2 id="campaigns-heading" class="text-2xl font-bold text-foreground sm:text-3xl">{{ __('Our campaigns') }}</h2>

    @if ($campaigns->isEmpty())
        <div class="mt-6 rounded-xl border border-dashed border-input bg-card px-6 py-12 text-center">
            <p class="text-xl font-semibold text-foreground">{{ __('No campaigns are open right now') }}</p>
            <p class="mt-2 text-muted-foreground">{{ __(':charity has no active campaigns at the moment. Please check back soon.', ['charity' => $tenant->name]) }}</p>
        </div>
    @else
        <p class="mt-1 text-muted-foreground">{{ $campaignCount }}</p>

        {{-- Newest campaign, wide. --}}
        @php($f = $details($featured, true))
        <article class="mt-6 grid overflow-hidden rounded-xl border border-border bg-card shadow-sm md:grid-cols-[1.15fr_1fr]" aria-labelledby="campaign-{{ $featured->id }}">
            @if ($featured->imageUrl())
                <img src="{{ $featured->imageUrl() }}" alt="" width="1280" height="720" loading="lazy"
                    class="aspect-video size-full bg-muted object-cover md:aspect-auto">
            @endif
            <div @class(['flex flex-col p-6 sm:p-8', 'md:col-span-2' => ! $featured->imageUrl()])>
                <h3 id="campaign-{{ $featured->id }}" class="text-2xl font-bold leading-snug text-foreground sm:text-3xl">
                    <a href="{{ $f['url'] }}" class="hover:underline">{{ $featured->title }}</a>
                </h3>
                <p class="mt-3 text-muted-foreground">{{ $f['excerpt'] }}</p>

                <div class="mt-auto pt-8">
                    <p class="text-3xl font-bold text-foreground">{{ $f['raised'] }}</p>
                    <p class="text-muted-foreground">{{ __('raised of :goal', ['goal' => $f['goal']]) }}</p>
                    <div class="mt-4 flex items-center gap-3">
                        <x-progress-bar class="h-3" fill="bg-[var(--brand-primary)]" :value="$f['percent']" :label="__('Donations raised')" />
                        <span class="shrink-0 font-semibold text-foreground">{{ $f['percentText'] }}</span>
                    </div>
                    @if ($featured->ends_at)
                        <p class="mt-3 text-sm text-muted-foreground">{{ __('Ends on :date', ['date' => $featured->ends_at->translatedFormat('j F Y')]) }}</p>
                    @endif
                    <a href="{{ $f['url'] }}" aria-describedby="campaign-{{ $featured->id }}"
                        class="mt-6 inline-flex min-h-12 items-center justify-center rounded-lg bg-[var(--brand-primary)] px-8 py-3 text-lg font-bold text-[var(--brand-on-primary)] transition-opacity duration-150 hover:opacity-90">
                        {{ $donateLabel }}
                    </a>
                </div>
            </div>
        </article>

        @if ($others->isNotEmpty())
            <h3 class="mt-10 text-xl font-bold text-foreground">{{ __('More campaigns') }}</h3>
            <ul class="mt-4 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($others as $campaign)
                    @php($c = $details($campaign, false))
                    <li class="flex flex-col overflow-hidden rounded-xl border border-border bg-card shadow-sm transition-shadow duration-200 hover:shadow-md">
                        @if ($campaign->imageUrl())
                            <img src="{{ $campaign->imageUrl() }}" alt="" width="640" height="360" loading="lazy" class="aspect-video w-full bg-muted object-cover">
                        @endif
                        <div class="flex flex-1 flex-col p-5">
                            <h4 id="campaign-{{ $campaign->id }}" class="text-lg font-semibold leading-snug text-foreground">
                                <a href="{{ $c['url'] }}" class="hover:underline">{{ $campaign->title }}</a>
                            </h4>
                            <p class="mt-2 text-sm text-muted-foreground">{{ $c['excerpt'] }}</p>
                            <div class="mt-auto pt-5">
                                <p class="text-foreground"><span class="text-xl font-bold">{{ $c['raised'] }}</span> <span class="text-sm text-muted-foreground">{{ __('raised of :goal', ['goal' => $c['goal']]) }}</span></p>
                                <div class="mt-2 flex items-center gap-3">
                                    <x-progress-bar fill="bg-[var(--brand-primary)]" :value="$c['percent']" :label="__('Donations raised')" />
                                    <span class="shrink-0 text-sm font-semibold text-foreground">{{ $c['percentText'] }}</span>
                                </div>
                                @if ($campaign->ends_at)
                                    <p class="mt-2 text-sm text-muted-foreground">{{ __('Ends on :date', ['date' => $campaign->ends_at->translatedFormat('j F Y')]) }}</p>
                                @endif
                                <a href="{{ $c['url'] }}" aria-describedby="campaign-{{ $campaign->id }}"
                                    class="mt-4 inline-flex min-h-11 w-full items-center justify-center rounded-lg bg-[var(--brand-primary)] px-4 py-2 font-semibold text-[var(--brand-on-primary)] transition-opacity duration-150 hover:opacity-90">
                                    {{ $donateLabel }}
                                </a>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    @endif
</section>
