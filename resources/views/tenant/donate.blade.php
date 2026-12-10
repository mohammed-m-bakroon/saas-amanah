@php
    use App\Domain\Campaigns\Enums\CampaignStatus;
    use App\Support\Money;
    use Illuminate\Support\Number;

    $locale = app()->getLocale();
    $donateButton = 'inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-full bg-gold px-6 py-3 text-lg font-bold text-on-gold shadow-sm transition-colors duration-150 hover:bg-gold-hover';
    $tint = 'bg-site-soft';
    $daysLeft = $campaign->daysLeft();
    $completed = $campaign->status === CampaignStatus::Completed;
    $pageUrl = route('tenant.donate', $campaign);
@endphp
<x-layouts.public :title="$campaign->title" :description="\Illuminate\Support\Str::limit($campaign->description, 160)" :image="$campaign->imageUrl()" type="article">
    <nav aria-label="{{ __('Breadcrumb') }}" class="mb-6 text-sm">
        <ol class="flex flex-wrap items-center gap-1 text-muted-foreground">
            <li><a href="{{ $tenant->url() }}" class="inline-flex min-h-11 items-center hover:text-foreground hover:underline">{{ $tenant->name }}</a></li>
            <li aria-hidden="true"><x-icon name="chevron-down" class="size-4 -rotate-90 rtl:rotate-90" /></li>
            <li><a href="{{ $tenant->url() }}#campaigns" class="inline-flex min-h-11 items-center hover:text-foreground hover:underline">{{ __('Campaigns') }}</a></li>
        </ol>
    </nav>

    <div class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_25rem] lg:grid-rows-[auto_1fr] lg:gap-12">
        {{-- The campaign: photo, state, title, sharing. --}}
        <header class="lg:col-start-1">
            @if ($campaign->imageUrl())
                <img src="{{ $campaign->imageUrl() }}" alt="" width="1280" height="720" fetchpriority="high"
                    class="aspect-video w-full rounded-3xl bg-muted object-cover shadow-soft">
            @endif

            <div @class(['flex flex-wrap gap-2', 'mt-6' => $campaign->imageUrl()])>
                @if ($completed)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-success-bg px-3 py-1 text-sm font-semibold text-success">
                        <x-icon name="check-badge" class="size-4" />{{ __('Completed') }}
                    </span>
                @elseif ($daysLeft !== null)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-card px-3 py-1 text-sm font-semibold text-foreground shadow-sm">
                        <x-icon name="clock" class="size-4 text-muted-foreground" />
                        {{ $daysLeft === 0 ? __('Last day to give') : trans_choice('{1} :count day left|[2,*] :count days left', $daysLeft, ['count' => Number::format($daysLeft, locale: $locale)]) }}
                    </span>
                @endif
                @if ($campaign->progressPercent() >= 100)
                    <span class="inline-flex items-center gap-1.5 rounded-full {{ $tint }} px-3 py-1 text-sm font-semibold text-foreground">
                        <x-icon name="heart" class="size-4" />{{ __('Goal reached') }}
                    </span>
                @endif
            </div>

            <h1 id="campaign-title" class="mt-4 text-3xl font-bold leading-tight tracking-tight text-foreground text-balance sm:text-4xl lg:text-5xl">{{ $campaign->title }}</h1>
            <p class="mt-3 text-muted-foreground">{{ __('A campaign by :charity', ['charity' => $tenant->name]) }}</p>

            <div class="mt-6">
                @include('tenant.partials.share-links', ['url' => $pageUrl, 'text' => $campaign->title])
            </div>
        </header>

        {{-- Money panel + the gift. Comes right after the title on phones, sticks beside the story on wide screens. --}}
        <aside id="donate" class="scroll-mt-24 self-start lg:sticky lg:top-24 lg:col-start-2 lg:row-span-2 lg:row-start-1" aria-labelledby="donate-heading">
            <div class="rounded-3xl border border-border/60 bg-card p-6 shadow-soft sm:p-7">
                <livewire:public.campaign-progress :campaign="$campaign" />

                <div class="my-6 border-t border-border/70"></div>

                <h2 id="donate-heading" class="text-xl font-bold text-foreground">{{ __('Make a donation') }}</h2>

                @if (! $canDonate)
                    <p class="mt-4 rounded-2xl bg-muted p-4 text-foreground" role="status">
                        {{ $campaign->isOpenForDonations()
                            ? __(':charity is not taking online donations yet. Please check back soon.', ['charity' => $tenant->name])
                            : __('This campaign has ended. Thank you to everyone who gave.') }}
                    </p>
                    <a href="{{ $tenant->url() }}#campaigns" class="mt-4 inline-flex min-h-11 items-center font-semibold text-foreground underline underline-offset-4">{{ __('See open campaigns') }}</a>
                @else
                    @include('tenant.partials.donation-form', ['action' => route('tenant.donate.start', $campaign)])
                @endif
            </div>

            {{-- Peer-to-peer: supporters raise money for the campaign on their own page. --}}
            @if ($canFundraise)
                <section aria-labelledby="fundraise-heading" class="mt-6 rounded-3xl bg-site-soft p-6 sm:p-7">
                    <h2 id="fundraise-heading" class="text-lg font-bold text-foreground">{{ __('Fundraise for this campaign') }}</h2>
                    <p class="mt-2 text-foreground">{{ __('Start your own page, share it with friends and family, and every gift on it counts toward this campaign.') }}</p>
                    <a href="{{ route('tenant.fundraisers.create', $campaign) }}"
                        class="mt-4 inline-flex min-h-11 items-center gap-2 rounded-full border border-site bg-card px-5 py-2 font-semibold text-site transition-colors duration-150 hover:bg-site hover:text-on-site">
                        <x-icon name="megaphone" class="size-5" />{{ __('Start a fundraising page') }}
                    </a>
                </section>
            @endif
        </aside>

        {{-- The story, then the people who gave. --}}
        <div class="space-y-8 lg:col-start-1">
            <article aria-labelledby="story-heading" class="rounded-3xl border border-border/60 bg-card p-6 shadow-soft sm:p-8">
                <h2 id="story-heading" class="text-xl font-bold text-foreground">{{ __('About this campaign') }}</h2>
                <div class="mt-4 max-w-prose whitespace-pre-line text-lg leading-8 text-foreground">{{ $campaign->description }}</div>
            </article>

            @if ($updates->isNotEmpty())
                {{-- News from the charity, newest first, as a timeline (dates in order are the structure here). --}}
                <section aria-labelledby="updates-heading" class="rounded-3xl border border-border/60 bg-card p-6 shadow-soft sm:p-8">
                    <h2 id="updates-heading" class="text-xl font-bold text-foreground">{{ __('Updates') }}</h2>
                    <ol class="mt-6 space-y-8 border-s-2 border-site/25 ps-6">
                        @foreach ($updates as $update)
                            <li class="relative">
                                <span class="absolute -start-[1.95rem] top-1.5 size-3.5 rounded-full border-2 border-card bg-gold" aria-hidden="true"></span>
                                <article aria-labelledby="update-{{ $update->id }}">
                                    <p class="text-sm text-muted-foreground"><time datetime="{{ $update->created_at->toDateString() }}">{{ $update->created_at->translatedFormat('j F Y') }}</time></p>
                                    <h3 id="update-{{ $update->id }}" class="mt-1 text-lg font-bold leading-snug text-foreground">{{ $update->text('title') }}</h3>
                                    <p class="mt-2 max-w-prose whitespace-pre-line text-foreground">{{ $update->text('body') }}</p>
                                    @if ($update->imageUrl())
                                        <img src="{{ $update->imageUrl() }}" alt="" width="1280" height="720" loading="lazy" class="mt-4 aspect-video w-full rounded-2xl bg-muted object-cover">
                                    @endif
                                </article>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif

            @if ($topFundraisers->isNotEmpty())
                {{-- Peer-to-peer leaderboard: the supporters' pages that raised the most (public pages only). --}}
                <section aria-labelledby="top-fundraisers-heading" class="rounded-3xl border border-border/60 bg-card p-6 shadow-soft sm:p-8">
                    <h2 id="top-fundraisers-heading" class="text-xl font-bold text-foreground">{{ __('Top fundraisers') }}</h2>
                    <ol class="mt-4 divide-y divide-border/70">
                        @foreach ($topFundraisers as $fundraiser)
                            <li class="flex items-center gap-4 py-3">
                                <span @class(['flex size-11 shrink-0 items-center justify-center rounded-full font-black', 'bg-gold text-on-gold' => $loop->first, $tint.' text-foreground' => ! $loop->first]) aria-hidden="true">{{ $loop->iteration }}</span>
                                <div class="min-w-0 flex-1">
                                    <a href="{{ route('tenant.fundraisers.show', $fundraiser) }}" class="block truncate font-semibold text-foreground hover:underline">{{ $fundraiser->publicName() }}</a>
                                    <p class="truncate text-sm text-muted-foreground">{{ $fundraiser->title }}</p>
                                </div>
                                <div class="shrink-0 text-end">
                                    <p class="font-bold text-foreground">{{ Money::format($fundraiser->raised_amount, $fundraiser->currency) }}</p>
                                    <p class="text-sm text-muted-foreground">{{ trans_choice(':count gift|:count gifts', $fundraiser->donations_count) }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif

            <section aria-labelledby="donors-heading" class="rounded-3xl border border-border/60 bg-card p-6 shadow-soft sm:p-8">
                <h2 id="donors-heading" class="text-xl font-bold text-foreground">{{ __('Recent donors') }}</h2>
                @if ($recentDonations->isEmpty())
                    <p class="mt-3 text-muted-foreground">
                        {{ $canDonate ? __('No gifts yet. Yours can be the first.') : __('No gifts were made to this campaign.') }}
                    </p>
                @else
                    <ul class="mt-4 divide-y divide-border/70">
                        @foreach ($recentDonations as $donation)
                            @php($name = $donation->publicName())
                            <li class="flex items-center gap-4 py-3">
                                <span class="flex size-11 shrink-0 items-center justify-center rounded-full {{ $tint }} font-bold text-foreground" aria-hidden="true">
                                    @if ($donation->is_anonymous || $donation->donor_name === null)
                                        <x-icon name="heart" class="size-5" />
                                    @else
                                        {{ mb_substr($name, 0, 1) }}
                                    @endif
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-semibold text-foreground">{{ $name }}</p>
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

    {{-- Phones: the Donate button stays in reach while reading the story. --}}
    @if ($canDonate)
        <x-slot:bottomBar>
            <a href="#donate" class="{{ $donateButton }}">{{ __('Donate') }}</a>
        </x-slot:bottomBar>
    @endif
</x-layouts.public>
