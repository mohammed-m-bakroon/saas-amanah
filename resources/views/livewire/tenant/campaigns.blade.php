@php
    use App\Domain\Campaigns\Enums\CampaignStatus;
    use App\Support\Money;
    use Illuminate\Support\Number;

    $canManage = auth()->user()->can('manageCampaigns', $this->tenant);
    $locale = app()->getLocale();
    $th = 'px-4 py-3 text-start text-xs font-semibold text-muted-foreground';
    $td = 'px-4 py-3 text-sm';
    // Icon-only row actions: the aria-label is the name, the title shows it on hover.
    $iconAction = 'inline-flex size-11 items-center justify-center rounded-xl transition-colors duration-150';
@endphp

<div class="space-y-4">
    <x-page-header :title="__('Campaigns')" :description="__('Plan and follow your fundraising campaigns.')" class="!mb-2">
        @if ($canManage)
            <x-slot:actions>
                <a href="{{ route('tenant.campaigns.create') }}" class="inline-flex min-h-11 items-center gap-2 rounded-full bg-primary px-4 text-sm font-semibold text-on-primary transition-colors duration-150 hover:bg-primary-hover">
                    <x-icon name="plus" class="size-5" />
                    {{ __('New campaign') }}
                </a>
            </x-slot:actions>
        @endif
    </x-page-header>

    <div aria-live="polite">
        @if ($status)
            <p class="flex items-center gap-2 rounded-2xl bg-success-bg p-3 text-sm font-medium text-success ring-1 ring-success/20" role="status">
                <x-icon name="check-circle" class="size-5" />{{ $status }}
            </p>
        @endif
        @if ($error)
            <p class="flex items-center gap-2 rounded-3xl bg-card p-3 text-sm font-medium text-destructive ring-1 ring-destructive/30" role="alert">
                <x-icon name="warning" class="size-5" />{{ $error }}
            </p>
        @endif
    </div>

    <section class="overflow-hidden rounded-3xl border border-border/60 bg-card shadow-soft" aria-label="{{ __('Campaigns') }}">
        <div class="flex flex-wrap items-center gap-3 p-4">
            <div class="relative min-w-0 flex-1 sm:max-w-sm">
                <label for="campaign-search" class="sr-only">{{ __('Search campaigns') }}</label>
                <x-icon name="search" class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                <input id="campaign-search" type="search" wire:model.live.debounce.400ms="search" placeholder="{{ __('Search campaigns…') }}" autocomplete="off"
                    class="block min-h-11 w-full rounded-xl border border-border bg-card pe-3 ps-9 text-sm text-foreground placeholder:text-muted-foreground focus:border-input">
            </div>
        </div>

        @if (trim($search) !== '')
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-canvas/60 px-4 py-2 sm:px-6">
                <p class="text-sm text-foreground" role="status">
                    {{ trans_choice(':count campaign matches “:search”.|:count campaigns match “:search”.', $this->campaigns->count(), ['search' => trim($search)]) }}
                </p>
                <button type="button" wire:click="clearSearch" class="inline-flex min-h-11 items-center text-sm font-medium text-primary-ink underline underline-offset-2 hover:text-primary-ink-hover">{{ __('Clear search') }}</button>
            </div>
        @endif

        @if ($this->campaigns->isEmpty())
            <div class="flex flex-col items-center border-t border-border px-6 py-16 text-center">
                <span class="flex size-12 items-center justify-center rounded-full bg-primary/10 text-primary-ink"><x-icon name="megaphone" class="size-6" /></span>
                @if (trim($search) !== '')
                    <h2 class="mt-3 font-semibold text-foreground">{{ __('No campaigns match your search') }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground">{{ __('Try another word, in Arabic or English.') }}</p>
                @else
                    <h2 class="mt-3 font-semibold text-foreground">{{ __('No campaigns yet') }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ $canManage ? __('Create your first campaign to start collecting donations.') : __('Your charity has not created any campaigns yet.') }}
                    </p>
                @endif
            </div>
        @else
            <div class="overflow-x-auto border-t border-border">
                <table class="w-full min-w-[48rem]">
                    <thead class="border-b border-border bg-muted/60">
                        <tr>
                            <th scope="col" class="{{ $th }} sm:ps-6">{{ __('Campaign') }}</th>
                            <th scope="col" class="{{ $th }}">{{ __('Status') }}</th>
                            <th scope="col" class="{{ $th }} w-56">{{ __('Raised') }}</th>
                            <th scope="col" class="{{ $th }}">{{ __('End date') }}</th>
                            @if ($canManage)
                                <th scope="col" class="{{ $th }} text-end sm:pe-6">{{ __('Actions') }}</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @foreach ($this->campaigns as $campaign)
                            <tr wire:key="campaign-{{ $campaign->id }}" class="transition-colors duration-75 hover:bg-canvas/50">
                                <td class="{{ $td }} sm:ps-6">
                                    <div class="flex items-center gap-3">
                                        @if ($campaign->imageUrl())
                                            <img src="{{ $campaign->imageUrl() }}" alt="" width="56" height="40" loading="lazy" class="h-10 w-14 shrink-0 rounded-xl bg-muted object-cover">
                                        @else
                                            <span class="flex h-10 w-14 shrink-0 items-center justify-center rounded-xl bg-canvas text-muted-foreground" aria-hidden="true"><x-icon name="photo" /></span>
                                        @endif
                                        <p class="min-w-0 max-w-xs truncate font-medium text-foreground">{{ $campaign->title }}</p>
                                    </div>
                                </td>
                                <td class="{{ $td }}"><x-campaign-status :status="$campaign->status" /></td>
                                <td class="{{ $td }}">
                                    <div class="flex items-center gap-2">
                                        <x-progress-bar class="h-1.5" :value="$campaign->progressPercent()" :label="__('Donations raised')" />
                                        <span class="w-10 shrink-0 text-end text-xs text-muted-foreground">{{ Number::percentage($campaign->progressPercent(), locale: $locale) }}</span>
                                    </div>
                                    <p class="mt-1 text-xs text-muted-foreground">
                                        {{ __(':raised raised of :goal', [
                                            'raised' => Money::format($campaign->raised_amount, $campaign->currency),
                                            'goal' => Money::format($campaign->goal_amount, $campaign->currency),
                                        ]) }}
                                    </p>
                                </td>
                                <td class="{{ $td }} whitespace-nowrap text-muted-foreground">{{ $campaign->ends_at?->translatedFormat('j M Y') ?? '—' }}</td>
                                @if ($canManage)
                                    <td class="{{ $td }} sm:pe-6">
                                        <div class="flex justify-end gap-1">
                                            @if ($campaign->status->isEditable())
                                                <a href="{{ route('tenant.campaigns.edit', $campaign) }}" class="{{ $iconAction }} text-info hover:bg-info/10"
                                                    aria-label="{{ __('Edit') }}" title="{{ __('Edit') }}"><x-icon name="pencil" class="size-4" /></a>
                                            @endif
                                            @if ($campaign->isPublic())
                                                <a href="{{ route('tenant.campaigns.updates', $campaign) }}" class="{{ $iconAction }} text-foreground hover:bg-muted"
                                                    aria-label="{{ __('Post updates') }}" title="{{ __('Post updates') }}"><x-icon name="newspaper" class="size-4" /></a>
                                                <a href="{{ route('tenant.campaigns.fundraisers', $campaign) }}" class="{{ $iconAction }} relative text-foreground hover:bg-muted"
                                                    aria-label="{{ __('Fundraisers') }}" title="{{ __('Fundraisers') }}"><x-icon name="users" class="size-4" />
                                                    @if ($campaign->pending_fundraisers_count > 0)
                                                        <span class="absolute end-1 top-1 min-w-4 rounded-full bg-warning-bg px-1 text-center text-[10px] font-bold leading-4 text-warning ring-1 ring-warning/40">{{ $campaign->pending_fundraisers_count }}<span class="sr-only"> {{ __('waiting for approval') }}</span></span>
                                                    @endif
                                                </a>
                                            @endif
                                            @switch($campaign->status)
                                                @case(CampaignStatus::Draft)
                                                    <button type="button" wire:click="publish({{ $campaign->id }})"
                                                        wire:confirm="{{ __('Publish this campaign? It will be visible to the public.') }}"
                                                        class="{{ $iconAction }} text-primary-ink hover:bg-primary/10"
                                                        aria-label="{{ __('Publish') }}" title="{{ __('Publish') }}"><x-icon name="paper-airplane" class="size-4 rtl:-scale-x-100" /></button>
                                                    <button type="button" wire:click="delete({{ $campaign->id }})"
                                                        wire:confirm="{{ __('Delete this draft? This cannot be undone.') }}"
                                                        class="{{ $iconAction }} text-destructive hover:bg-destructive/10"
                                                        aria-label="{{ __('Delete') }}" title="{{ __('Delete') }}"><x-icon name="trash" class="size-4" /></button>
                                                    @break
                                                @case(CampaignStatus::Published)
                                                    <button type="button" wire:click="complete({{ $campaign->id }})"
                                                        wire:confirm="{{ __('Mark this campaign as completed? It will stop accepting donations.') }}"
                                                        class="{{ $iconAction }} text-primary-ink hover:bg-primary/10"
                                                        aria-label="{{ __('Mark as completed') }}" title="{{ __('Mark as completed') }}"><x-icon name="flag" class="size-4" /></button>
                                                    @break
                                                @case(CampaignStatus::Completed)
                                                    <button type="button" wire:click="archive({{ $campaign->id }})"
                                                        wire:confirm="{{ __('Archive this campaign?') }}"
                                                        class="{{ $iconAction }} text-muted-foreground hover:bg-canvas hover:text-foreground"
                                                        aria-label="{{ __('Archive') }}" title="{{ __('Archive') }}"><x-icon name="archive-box" class="size-4" /></button>
                                                    @break
                                            @endswitch
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
