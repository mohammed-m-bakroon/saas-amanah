@php
    use App\Domain\Campaigns\Enums\CampaignStatus;
    use App\Support\Money;

    $canManage = auth()->user()->can('manageCampaigns', $this->tenant);
    $link = 'inline-flex min-h-11 items-center text-sm font-medium underline underline-offset-2';
@endphp

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-bold text-foreground">{{ __('Campaigns') }}</h1>
        @if ($canManage)
            <a href="{{ route('tenant.campaigns.create') }}" class="inline-flex min-h-11 items-center gap-2 rounded-md bg-primary px-4 py-2 font-semibold text-on-primary transition-colors duration-150 hover:bg-primary-hover">
                <svg class="size-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                </svg>
                {{ __('New campaign') }}
            </a>
        @endif
    </div>

    <div aria-live="polite">
        @if ($status)
            <p class="rounded-md border border-success/20 bg-success-bg p-3 text-sm text-success" role="status">{{ $status }}</p>
        @endif
        @if ($error)
            <p class="rounded-md border border-destructive/30 bg-card p-3 text-sm text-destructive" role="alert">{{ $error }}</p>
        @endif
    </div>

    @if (trim($search) !== '')
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-card px-4 py-2">
            <p class="text-sm text-foreground" role="status">
                {{ trans_choice(':count campaign matches “:search”.|:count campaigns match “:search”.', $this->campaigns->count(), ['search' => trim($search)]) }}
            </p>
            <button type="button" wire:click="clearSearch" class="{{ $link }} text-primary hover:text-primary-hover">{{ __('Clear search') }}</button>
        </div>
    @endif

    @if ($this->campaigns->isEmpty() && trim($search) !== '')
        <div class="rounded-lg border border-dashed border-input bg-card p-10 text-center">
            <h2 class="text-lg font-semibold text-foreground">{{ __('No campaigns match your search') }}</h2>
            <p class="mt-1 text-muted-foreground">{{ __('Try another word, in Arabic or English.') }}</p>
        </div>
    @elseif ($this->campaigns->isEmpty())
        <div class="rounded-lg border border-dashed border-input bg-card p-10 text-center">
            <h2 class="text-lg font-semibold text-foreground">{{ __('No campaigns yet') }}</h2>
            <p class="mt-1 text-muted-foreground">
                {{ $canManage ? __('Create your first campaign to start collecting donations.') : __('Your charity has not created any campaigns yet.') }}
            </p>
        </div>
    @else
        <ul class="space-y-4">
            @foreach ($this->campaigns as $campaign)
                <li wire:key="campaign-{{ $campaign->id }}" class="flex flex-col gap-4 rounded-lg border border-border bg-card p-4 shadow-sm sm:flex-row">
                    @if ($campaign->imageUrl())
                        <img src="{{ $campaign->imageUrl() }}" alt="" loading="lazy" class="aspect-video w-full shrink-0 rounded-md bg-muted object-cover sm:w-40">
                    @else
                        <div class="hidden aspect-video w-40 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground sm:flex" aria-hidden="true">
                            <svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.16-5.16a2.25 2.25 0 0 1 3.18 0l5.16 5.16m-1.5-1.5 1.41-1.41a2.25 2.25 0 0 1 3.18 0l2.91 2.91M3.75 21h16.5A1.5 1.5 0 0 0 21.75 19.5V4.5A1.5 1.5 0 0 0 20.25 3H3.75A1.5 1.5 0 0 0 2.25 4.5v15A1.5 1.5 0 0 0 3.75 21Z" />
                            </svg>
                        </div>
                    @endif

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <h2 class="text-lg font-semibold text-foreground">{{ $campaign->title }}</h2>
                            <x-campaign-status :status="$campaign->status" />
                        </div>

                        <x-progress-bar class="mt-3" :value="$campaign->progressPercent()" :label="__('Donations raised')" />
                        <p class="mt-2 text-sm text-muted-foreground">
                            {{ __(':raised raised of :goal', [
                                'raised' => Money::format($campaign->raised_amount, $campaign->currency),
                                'goal' => Money::format($campaign->goal_amount, $campaign->currency),
                            ]) }}
                            @if ($campaign->ends_at)
                                · {{ __('Ends :date', ['date' => $campaign->ends_at->translatedFormat('j F Y')]) }}
                            @endif
                        </p>

                        @if ($canManage)
                            <div class="mt-2 flex flex-wrap items-center gap-x-4">
                                @if ($campaign->status->isEditable())
                                    <a href="{{ route('tenant.campaigns.edit', $campaign) }}" class="{{ $link }} text-primary hover:text-primary-hover">{{ __('Edit') }}</a>
                                @endif
                                @switch($campaign->status)
                                    @case(CampaignStatus::Draft)
                                        <button type="button" wire:click="publish({{ $campaign->id }})"
                                            wire:confirm="{{ __('Publish this campaign? It will be visible to the public.') }}"
                                            class="{{ $link }} text-primary hover:text-primary-hover">{{ __('Publish') }}</button>
                                        <button type="button" wire:click="delete({{ $campaign->id }})"
                                            wire:confirm="{{ __('Delete this draft? This cannot be undone.') }}"
                                            class="{{ $link }} text-destructive">{{ __('Delete') }}</button>
                                        @break
                                    @case(CampaignStatus::Published)
                                        <button type="button" wire:click="complete({{ $campaign->id }})"
                                            wire:confirm="{{ __('Mark this campaign as completed? It will stop accepting donations.') }}"
                                            class="{{ $link }} text-primary hover:text-primary-hover">{{ __('Mark as completed') }}</button>
                                        @break
                                    @case(CampaignStatus::Completed)
                                        <button type="button" wire:click="archive({{ $campaign->id }})"
                                            wire:confirm="{{ __('Archive this campaign?') }}"
                                            class="{{ $link }} text-muted-foreground hover:text-foreground">{{ __('Archive') }}</button>
                                        @break
                                @endswitch
                            </div>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</div>
