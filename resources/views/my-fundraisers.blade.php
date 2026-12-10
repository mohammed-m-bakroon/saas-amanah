@php
    use App\Domain\Fundraising\Enums\FundraiserStatus;
    use App\Support\Money;
@endphp

{{-- Peer-to-peer: the signed-in supporter's pages at every charity, with progress and status. --}}
<x-layouts.app :title="__('My fundraisers')">
    <div class="mx-auto max-w-3xl">
        <h1 class="text-3xl font-black tracking-tight text-foreground">{{ __('My fundraisers') }}</h1>
        <p class="mt-2 text-muted-foreground">{{ __('Your fundraising pages. Every gift on them goes straight to the charity.') }}</p>

        @if ($fundraisers->isEmpty())
            <div class="mt-8 rounded-3xl border border-border/60 bg-card p-8 text-center shadow-soft">
                <x-icon name="megaphone" class="mx-auto size-10 text-muted-foreground" />
                <p class="mt-3 font-semibold text-foreground">{{ __('You have no fundraising pages yet') }}</p>
                <p class="mt-1 text-sm text-muted-foreground">{{ __('Open a charity’s campaign and choose “Start a fundraising page”.') }}</p>
            </div>
        @else
            <ul class="mt-8 space-y-4">
                @foreach ($fundraisers as $fundraiser)
                    <li class="rounded-3xl border border-border/60 bg-card p-6 shadow-soft">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-sm text-muted-foreground">{{ $fundraiser->tenant->name }} · {{ $fundraiser->campaign->title }}</p>
                                <h2 class="mt-1 text-xl font-bold text-foreground">{{ $fundraiser->title }}</h2>
                            </div>
                            <x-badge :color="$fundraiser->status->color()">{{ $fundraiser->status->label() }}</x-badge>
                        </div>

                        <p class="mt-4"><span class="text-2xl font-black text-foreground">{{ Money::format($fundraiser->raised_amount, $fundraiser->currency) }}</span>
                            <span class="text-muted-foreground">{{ __('raised of :goal', ['goal' => Money::format($fundraiser->goal_amount, $fundraiser->currency)]) }}</span></p>
                        <div class="mt-2 flex items-center gap-3">
                            <x-progress-bar :value="$fundraiser->progressPercent()" :label="__('Raised on this page')" class="flex-1" />
                            <span class="text-sm text-muted-foreground">{{ $fundraiser->progressPercent() }}% · {{ trans_choice(':count gift|:count gifts', $fundraiser->donations_count) }}</span>
                        </div>

                        @if ($fundraiser->status === FundraiserStatus::Pending)
                            <p class="mt-4 text-sm text-muted-foreground">{{ __('Waiting for :charity to approve it. Only you can see it for now.', ['charity' => $fundraiser->tenant->name]) }}</p>
                        @elseif ($fundraiser->status === FundraiserStatus::Hidden)
                            <p class="mt-4 text-sm text-muted-foreground">{{ __(':charity has hidden this page. Only you can see it.', ['charity' => $fundraiser->tenant->name]) }}</p>
                        @endif

                        <a href="{{ $fundraiser->url($fundraiser->tenant) }}"
                            class="mt-4 inline-flex min-h-11 items-center gap-2 rounded-full bg-primary px-5 text-sm font-semibold text-on-primary transition-colors duration-150 hover:bg-primary-hover">
                            {{ $fundraiser->status === FundraiserStatus::Live ? __('Open and share') : __('Open page') }}
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-layouts.app>
