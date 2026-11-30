@php
    use App\Support\Money;
    use Illuminate\Support\Number;
    use Illuminate\Support\Str;

    $locale = app()->getLocale();
    $featured = $campaigns->first();
    $others = $campaigns->slice(1);
@endphp
<x-layouts.public :description="trans_choice(':count campaign is raising donations now.|:count campaigns are raising donations now.', $campaigns->count())">
    @if ($campaigns->isNotEmpty())
        <x-slot:tagline>{{ trans_choice(':count campaign is raising donations now.|:count campaigns are raising donations now.', $campaigns->count()) }}</x-slot:tagline>
    @endif

    <h1 class="sr-only">{{ __('Campaigns of :charity', ['charity' => $tenant->name]) }}</h1>

    @if ($campaigns->isEmpty())
        <div class="mx-auto max-w-lg py-12 text-center">
            <h2 class="text-2xl font-bold text-foreground">{{ __('No campaigns are open right now') }}</h2>
            <p class="mt-2 text-muted-foreground">{{ __(':charity has no active campaigns at the moment. Please check back soon.', ['charity' => $tenant->name]) }}</p>
        </div>
    @else
        @php
            $render = function ($campaign, bool $isFeatured) use ($locale) {
                return [
                    'percent' => $campaign->progressPercent(),
                    'percentText' => Number::percentage($campaign->progressPercent(), locale: $locale),
                    'raised' => Money::format($campaign->raised_amount, $campaign->currency),
                    'goal' => Money::format($campaign->goal_amount, $campaign->currency),
                    'excerpt' => Str::limit($campaign->description, $isFeatured ? 280 : 140),
                ];
            };
        @endphp

        <div class="space-y-10">
            {{-- Newest campaign, wide. --}}
            @php($f = $render($featured, true))
            <article class="grid overflow-hidden rounded-2xl border border-border bg-card md:grid-cols-[1.15fr_1fr]" aria-labelledby="campaign-{{ $featured->id }}">
                @if ($featured->imageUrl())
                    <img src="{{ $featured->imageUrl() }}" alt="" width="1280" height="720" fetchpriority="high"
                        class="aspect-video size-full bg-muted object-cover md:aspect-auto">
                @endif
                <div @class(['flex flex-col p-6 sm:p-8', 'md:col-span-2' => ! $featured->imageUrl()])>
                    <h2 id="campaign-{{ $featured->id }}" class="text-2xl font-bold leading-snug text-foreground sm:text-3xl">{{ $featured->title }}</h2>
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
                    </div>
                </div>
            </article>

            @if ($others->isNotEmpty())
                <section aria-labelledby="more-campaigns">
                    <h2 id="more-campaigns" class="text-xl font-bold text-foreground">{{ __('More campaigns') }}</h2>
                    <ul class="mt-4 grid gap-6 sm:grid-cols-2">
                        @foreach ($others as $campaign)
                            @php($c = $render($campaign, false))
                            <li class="flex flex-col overflow-hidden rounded-xl border border-border bg-card">
                                @if ($campaign->imageUrl())
                                    <img src="{{ $campaign->imageUrl() }}" alt="" width="640" height="360" loading="lazy" class="aspect-video w-full bg-muted object-cover">
                                @endif
                                <div class="flex flex-1 flex-col p-5">
                                    <h3 class="text-lg font-semibold leading-snug text-foreground">{{ $campaign->title }}</h3>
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
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
    @endif
</x-layouts.public>
