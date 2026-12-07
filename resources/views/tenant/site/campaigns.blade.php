@php
    use App\Support\Money;
@endphp
<section id="campaigns" aria-labelledby="campaigns-heading" class="scroll-mt-24">
    <h2 id="campaigns-heading" class="text-2xl font-bold text-foreground sm:text-3xl">{{ __('Our campaigns') }}</h2>

    @if ($campaigns->isEmpty())
        <div class="mt-6 rounded-3xl border border-dashed border-input bg-card px-6 py-12 text-center">
            <p class="text-xl font-semibold text-foreground">{{ __('No campaigns are open right now') }}</p>
            <p class="mt-2 text-muted-foreground">{{ __(':charity has no active campaigns at the moment. Please check back soon.', ['charity' => $tenant->name]) }}</p>
        </div>
    @else
        <p class="mt-1 text-muted-foreground">{{ $campaignCount }}</p>
        {{-- Every open campaign, newest first (the newest is also the hero's card). --}}
        <ul class="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($campaigns as $campaign)
                @include('tenant.partials.campaign-card')
            @endforeach
        </ul>
    @endif

    {{-- What the charity already achieved: completed campaigns stay visible, with what they raised. --}}
    @if ($completedCampaigns->isNotEmpty())
        <h3 class="mt-12 text-xl font-bold text-foreground">{{ __('Completed campaigns') }}</h3>
        <p class="mt-1 text-muted-foreground">{{ __('Thank you to everyone who made these possible.') }}</p>
        <ul class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($completedCampaigns as $campaign)
                <li class="flex items-center gap-4 rounded-3xl border border-border/60 bg-card p-4 shadow-soft">
                    @if ($campaign->imageUrl())
                        <img src="{{ $campaign->imageUrl() }}" alt="" width="160" height="160" loading="lazy" class="size-20 shrink-0 rounded-2xl bg-muted object-cover">
                    @else
                        <span class="flex size-20 shrink-0 items-center justify-center rounded-2xl bg-success-bg text-success" aria-hidden="true"><x-icon name="check-badge" class="size-8" /></span>
                    @endif
                    <div class="min-w-0">
                        <p class="inline-flex items-center gap-1 rounded-full bg-success-bg px-2.5 py-0.5 text-xs font-semibold text-success">
                            <x-icon name="check-badge" class="size-3.5" />{{ $campaign->progressPercent() >= 100 ? __('Goal reached') : __('Completed') }}
                        </p>
                        <h4 class="mt-1 font-semibold leading-snug text-foreground">
                            <a href="{{ route('tenant.donate', $campaign) }}" class="hover:underline">{{ $campaign->title }}</a>
                        </h4>
                        <p class="text-sm text-muted-foreground">{{ __(':amount raised', ['amount' => Money::format($campaign->raised_amount, $campaign->currency)]) }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>
