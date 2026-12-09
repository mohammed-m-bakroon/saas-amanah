@php use App\Support\Money; @endphp
{{-- Social proof right under the hero: the latest real gifts (anonymous donors stay anonymous). --}}
@if ($recentGifts->isNotEmpty())
    <section aria-labelledby="recent-gifts-heading" class="border-b border-border/60 bg-card">
        <div class="mx-auto flex max-w-6xl flex-col gap-3 px-4 py-4">
            <h2 id="recent-gifts-heading" class="flex shrink-0 items-center gap-2 text-sm font-bold text-foreground">
                <x-icon name="heart" class="size-5 text-site" />{{ __('Recent gifts') }}
            </h2>
            {{-- Phones: a row that scrolls sideways (focusable, so keyboards can scroll it); wide screens: five even columns. --}}
            <ul tabindex="0" aria-labelledby="recent-gifts-heading" class="-mx-4 flex snap-x gap-3 overflow-x-auto px-4 pb-1 lg:mx-0 lg:grid lg:grid-cols-5 lg:overflow-visible lg:px-0 lg:pb-0">
                @foreach ($recentGifts as $gift)
                    <li class="flex min-w-0 shrink-0 snap-start items-center gap-3 rounded-2xl bg-site-canvas px-3 py-2">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-site-soft text-sm font-bold text-site" aria-hidden="true">
                            @if ($gift->is_anonymous || $gift->donor_name === null)
                                <x-icon name="heart" class="size-4" />
                            @else
                                {{ mb_substr($gift->publicName(), 0, 1) }}
                            @endif
                        </span>
                        <p class="min-w-0 text-sm leading-tight">
                            <span class="block truncate font-semibold text-foreground">{{ $gift->publicName() }}</span>
                            <span class="block font-bold text-site">{{ Money::format($gift->amount, $gift->currency) }}</span>
                            <span class="block max-w-[14rem] truncate text-muted-foreground">{{ $gift->campaign?->title }}</span>
                            <time class="block text-xs text-muted-foreground" datetime="{{ $gift->paid_at?->toIso8601String() }}">{{ $gift->paid_at?->diffForHumans() }}</time>
                        </p>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
