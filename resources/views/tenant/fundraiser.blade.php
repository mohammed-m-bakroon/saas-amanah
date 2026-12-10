@php
    use App\Domain\Fundraising\Enums\FundraiserStatus;
    use App\Support\Money;
    use Illuminate\Support\Number;

    $locale = app()->getLocale();
    $pageUrl = route('tenant.fundraisers.show', $fundraiser);
    $owner = $fundraiser->publicName();
@endphp
{{--
    Peer-to-peer: a supporter's own page under a campaign. Their words and goal, their progress, the
    campaign's, and the same gift form as the campaign page (the gift counts toward both).
--}}
<x-layouts.public :title="$fundraiser->title" :description="\Illuminate\Support\Str::limit($fundraiser->story, 160)" :image="$campaign->imageUrl()" type="article">
    <nav aria-label="{{ __('Breadcrumb') }}" class="mb-6 text-sm">
        <ol class="flex flex-wrap items-center gap-1 text-muted-foreground">
            <li><a href="{{ $tenant->url() }}" class="inline-flex min-h-11 items-center hover:text-foreground hover:underline">{{ $tenant->name }}</a></li>
            <li aria-hidden="true"><x-icon name="chevron-down" class="size-4 -rotate-90 rtl:rotate-90" /></li>
            <li><a href="{{ route('tenant.donate', $campaign) }}" class="inline-flex min-h-11 items-center hover:text-foreground hover:underline">{{ $campaign->title }}</a></li>
        </ol>
    </nav>

    @if (session('status'))
        <p class="mb-6 flex items-start gap-2 rounded-2xl bg-success-bg p-4 font-medium text-success" role="status">
            <x-icon name="check-badge" class="mt-0.5 size-5 shrink-0" />{{ session('status') }}
        </p>
    @endif

    {{-- Only the owner ever sees a page that is not public. --}}
    @if ($isOwner && ! $fundraiser->status->isPublic())
        <p class="mb-6 flex items-start gap-2 rounded-2xl bg-warning-bg p-4 text-warning" role="status">
            <x-icon name="clock" class="mt-0.5 size-5 shrink-0" />
            {{ $fundraiser->status === FundraiserStatus::Pending
                ? __('Only you can see this page until :charity approves it.', ['charity' => $tenant->name])
                : __(':charity has hidden this page. Only you can see it.', ['charity' => $tenant->name]) }}
        </p>
    @endif

    @if ($isOwner)
        <p class="mb-6 text-sm">
            <a href="{{ route('my-fundraisers') }}" class="inline-flex min-h-11 items-center font-semibold text-foreground underline underline-offset-4">{{ __('All my fundraising pages') }}</a>
        </p>
    @endif

    <div class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_25rem] lg:grid-rows-[auto_1fr] lg:gap-12">
        <header class="lg:col-start-1">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-card px-3 py-1 text-sm font-semibold text-foreground shadow-sm">
                <x-icon name="megaphone" class="size-4 text-site" />{{ __('Fundraising for :campaign', ['campaign' => $campaign->title]) }}
            </span>
            <h1 class="mt-4 text-3xl font-black leading-tight tracking-tight text-foreground text-balance sm:text-4xl lg:text-5xl">{{ $fundraiser->title }}</h1>
            <p class="mt-3 text-muted-foreground">{{ __('A fundraising page by :name for :charity', ['name' => $owner, 'charity' => $tenant->name]) }}</p>

            @if ($fundraiser->status->isPublic())
                <div class="mt-6">
                    @include('tenant.partials.share-links', ['url' => $pageUrl, 'text' => $fundraiser->title])
                </div>
            @endif
        </header>

        <aside id="donate" class="scroll-mt-24 self-start lg:sticky lg:top-24 lg:col-start-2 lg:row-span-2 lg:row-start-1" aria-labelledby="donate-heading">
            <div class="rounded-3xl border border-border/60 bg-card p-6 shadow-soft sm:p-7">
                {{-- The supporter's own progress. --}}
                <p class="text-3xl font-black tracking-tight text-foreground">{{ Money::format($fundraiser->raised_amount, $fundraiser->currency) }}</p>
                <p class="mt-1 text-muted-foreground">{{ __('raised of :goal', ['goal' => Money::format($fundraiser->goal_amount, $fundraiser->currency)]) }}</p>
                <div class="mt-4 flex items-center gap-3">
                    <x-progress-bar :value="$fundraiser->progressPercent()" :label="__('Raised on this page')" fill="bg-site" />
                    <span class="shrink-0 text-sm font-semibold text-foreground">{{ Number::percentage($fundraiser->progressPercent(), locale: $locale) }}</span>
                </div>
                <p class="mt-3 text-sm text-muted-foreground">
                    {{ trans_choice('{0} No gifts yet|{1} :count gift|[2,*] :count gifts', $fundraiser->donations_count, ['count' => Number::format($fundraiser->donations_count, locale: $locale)]) }}
                </p>

                {{-- The campaign it belongs to. --}}
                <div class="mt-5 rounded-2xl bg-site-soft p-4 text-sm text-foreground">
                    {{ __('Campaign total: :raised of :goal', [
                        'raised' => Money::format($campaign->raised_amount, $campaign->currency),
                        'goal' => Money::format($campaign->goal_amount, $campaign->currency),
                    ]) }}
                </div>

                <div class="my-6 border-t border-border/70"></div>

                <h2 id="donate-heading" class="text-xl font-bold text-foreground">{{ __('Give through :name’s page', ['name' => $owner]) }}</h2>

                @if ($canDonate)
                    @include('tenant.partials.donation-form', ['action' => route('tenant.fundraisers.donate', $fundraiser)])
                @else
                    <p class="mt-4 rounded-2xl bg-muted p-4 text-foreground" role="status">
                        {{ $fundraiser->status->isPublic()
                            ? __('This fundraising page is not taking donations right now.')
                            : __('Gifts open once the page is public.') }}
                    </p>
                    <a href="{{ route('tenant.donate', $campaign) }}" class="mt-4 inline-flex min-h-11 items-center font-semibold text-foreground underline underline-offset-4">{{ __('Back to the campaign') }}</a>
                @endif
            </div>
        </aside>

        <div class="space-y-8 lg:col-start-1">
            <article aria-labelledby="story-heading" class="rounded-3xl border border-border/60 bg-card p-6 shadow-soft sm:p-8">
                <h2 id="story-heading" class="text-xl font-bold text-foreground">{{ __(':name’s story', ['name' => $owner]) }}</h2>
                {{-- dir="auto": the supporter writes in their own language, whatever the site's language is. --}}
                <div dir="auto" class="mt-4 max-w-prose whitespace-pre-line text-lg leading-8 text-foreground">{{ $fundraiser->story }}</div>
            </article>

            <section aria-labelledby="donors-heading" class="rounded-3xl border border-border/60 bg-card p-6 shadow-soft sm:p-8">
                <h2 id="donors-heading" class="text-xl font-bold text-foreground">{{ __('Recent donors') }}</h2>
                @if ($recentDonations->isEmpty())
                    <p class="mt-3 text-muted-foreground">{{ __('No gifts yet. Yours can be the first.') }}</p>
                @else
                    <ul class="mt-4 divide-y divide-border/70">
                        @foreach ($recentDonations as $donation)
                            <li class="flex items-center gap-4 py-3">
                                <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-site-soft text-foreground" aria-hidden="true">
                                    <x-icon name="heart" class="size-5" />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-semibold text-foreground">{{ $donation->publicName() }}</p>
                                    <p class="text-sm text-muted-foreground">{{ $donation->paid_at?->diffForHumans() }}</p>
                                </div>
                                <p class="shrink-0 font-bold text-foreground">{{ Money::format($donation->amount, $donation->currency) }}</p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>

    @if ($canDonate)
        <x-slot:bottomBar>
            <a href="#donate" class="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-full bg-gold px-6 py-3 text-lg font-bold text-on-gold shadow-sm transition-colors duration-150 hover:bg-gold-hover">{{ __('Donate') }}</a>
        </x-slot:bottomBar>
    @endif
</x-layouts.public>
