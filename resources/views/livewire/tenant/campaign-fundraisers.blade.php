@php
    use App\Domain\Fundraising\Enums\FundraiserStatus;
    use App\Support\Money;

    $campaign = $this->campaign;
    $locale = app()->getLocale();
    $th = 'px-4 py-3 text-start text-xs font-semibold text-muted-foreground';
    $td = 'px-4 py-3 text-sm';
    $iconAction = 'inline-flex size-11 items-center justify-center rounded-xl transition-colors duration-150';
    $tabs = ['' => __('All')] + collect(FundraiserStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $status->label()])->all();
    $baseUrl = route('tenant.campaigns.fundraisers', $campaign);
@endphp

<div class="space-y-4">
    <x-page-header :title="__('Fundraisers')" :description="__('Supporters’ own pages for this campaign. Every gift on them goes to your charity and counts toward the campaign.')"
        :breadcrumbs="[route('tenant.campaigns') => __('Campaigns'), $campaign->title, __('Fundraisers')]" class="!mb-2">
        <x-slot:actions>
            @if ($campaign->status->isEditable())
                <a href="{{ route('tenant.campaigns.edit', $campaign) }}"
                    class="inline-flex min-h-11 items-center gap-2 rounded-full border border-border bg-card px-4 text-sm font-semibold text-foreground transition-colors duration-150 hover:bg-muted">
                    <x-icon name="pencil" class="size-4" />{{ __('Fundraising settings') }}
                </a>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (! $planAllows)
        <p class="flex items-start gap-2 rounded-2xl bg-warning-bg p-3 text-sm text-warning ring-1 ring-warning/20">
            <x-icon name="info" class="mt-0.5 size-5 shrink-0" />
            <span>{{ __('Your plan does not include supporter fundraising, so nobody can start a new page. Pages already made keep working.') }}
                @can('manageBilling', $this->tenant)<a href="{{ route('tenant.billing') }}" class="font-semibold underline">{{ __('See plans') }}</a>@endcan</span>
        </p>
    @elseif (! $campaign->fundraising_enabled)
        <p class="flex items-start gap-2 rounded-2xl bg-muted p-3 text-sm text-muted-foreground">
            <x-icon name="info" class="mt-0.5 size-5 shrink-0" />
            <span>{{ __('Supporters cannot start new pages for this campaign. Turn it on in the campaign’s fundraising settings.') }}</span>
        </p>
    @endif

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

    <nav aria-label="{{ __('Filter by status') }}" class="flex flex-wrap gap-2">
        @foreach ($tabs as $value => $label)
            @php
                $active = $filter === $value;
            @endphp
            <a href="{{ $value === '' ? $baseUrl : $baseUrl.'?filter='.$value }}" @if ($active) aria-current="page" @endif
                @class([
                    'inline-flex min-h-11 items-center gap-2 rounded-full px-4 text-sm font-semibold transition-colors duration-150',
                    'bg-primary text-on-primary' => $active,
                    'border border-border bg-card text-foreground hover:bg-muted' => ! $active,
                ])>
                {{ $label }}
                <span @class(['rounded-full px-2 text-xs', 'bg-on-primary/15' => $active, 'bg-muted text-muted-foreground' => ! $active])>{{ $this->counts[$value] }}</span>
            </a>
        @endforeach
    </nav>

    <section class="overflow-hidden rounded-3xl border border-border/60 bg-card shadow-soft" aria-label="{{ __('Fundraisers') }}">
        @if ($this->fundraisers->isEmpty())
            <div class="px-6 py-12 text-center">
                <x-icon name="users" class="mx-auto size-10 text-muted-foreground" />
                <p class="mt-3 font-semibold text-foreground">{{ $filter === '' ? __('No fundraising pages yet') : __('No pages with this status') }}</p>
                @if ($filter === '')
                    <p class="mt-1 text-sm text-muted-foreground">{{ __('When supporters start their own pages for this campaign, they show up here.') }}</p>
                @endif
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full">
                    <thead class="border-b border-border bg-muted/60">
                        <tr>
                            <th scope="col" class="{{ $th }} sm:ps-6">{{ __('Fundraiser') }}</th>
                            <th scope="col" class="{{ $th }}">{{ __('Status') }}</th>
                            <th scope="col" class="{{ $th }} w-56">{{ __('Raised') }}</th>
                            <th scope="col" class="{{ $th }}">{{ __('Gifts') }}</th>
                            <th scope="col" class="{{ $th }}">{{ __('Started') }}</th>
                            <th scope="col" class="{{ $th }} text-end sm:pe-6">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/60">
                        @foreach ($this->fundraisers as $fundraiser)
                            @php
                                $percent = $fundraiser->progressPercent();
                            @endphp
                            <tr wire:key="fundraiser-{{ $fundraiser->id }}">
                                <td class="{{ $td }} sm:ps-6">
                                    <a href="{{ route('tenant.fundraisers.show', $fundraiser) }}" target="_blank" rel="noopener" class="font-semibold text-foreground hover:text-primary-ink hover:underline">
                                        {{ $fundraiser->title }}<span class="sr-only"> ({{ __('opens in a new tab') }})</span>
                                    </a>
                                    <p class="text-muted-foreground">{{ $fundraiser->user->name }} · <span dir="ltr">{{ $fundraiser->user->email }}</span></p>
                                    @if ($fundraiser->display_name !== null)
                                        <p class="text-xs text-muted-foreground">{{ __('Shown as “:name”', ['name' => $fundraiser->display_name]) }}</p>
                                    @endif
                                </td>
                                <td class="{{ $td }}"><x-badge :color="$fundraiser->status->color()">{{ $fundraiser->status->label() }}</x-badge></td>
                                <td class="{{ $td }}">
                                    <p class="whitespace-nowrap"><span class="font-semibold">{{ Money::format($fundraiser->raised_amount, $fundraiser->currency, $locale) }}</span>
                                        <span class="text-muted-foreground">/ {{ Money::format($fundraiser->goal_amount, $fundraiser->currency, $locale) }}</span></p>
                                    <div class="mt-1.5 flex items-center gap-2">
                                        <x-progress-bar :value="$percent" :label="__('Raised toward the page goal')" class="flex-1" />
                                        <span class="text-xs text-muted-foreground">{{ $percent }}%</span>
                                    </div>
                                </td>
                                <td class="{{ $td }}">{{ $fundraiser->donations_count }}</td>
                                <td class="{{ $td }} whitespace-nowrap text-muted-foreground">{{ $fundraiser->created_at->translatedFormat('j M Y') }}</td>
                                <td class="{{ $td }} sm:pe-6">
                                    <div class="flex justify-end gap-1">
                                        @if ($fundraiser->status === FundraiserStatus::Pending)
                                            <button type="button" wire:click="changeStatus({{ $fundraiser->id }}, 'live')"
                                                class="{{ $iconAction }} text-success hover:bg-success-bg"
                                                aria-label="{{ __('Approve') }}" title="{{ __('Approve') }}"><x-icon name="check-circle" class="size-5" /></button>
                                        @elseif ($fundraiser->status === FundraiserStatus::Hidden)
                                            <button type="button" wire:click="changeStatus({{ $fundraiser->id }}, 'live')"
                                                class="{{ $iconAction }} text-foreground hover:bg-muted"
                                                aria-label="{{ __('Show again') }}" title="{{ __('Show again') }}"><x-icon name="eye" class="size-5" /></button>
                                        @endif
                                        @if ($fundraiser->status->canTransitionTo(FundraiserStatus::Hidden))
                                            <button type="button" wire:click="changeStatus({{ $fundraiser->id }}, 'hidden')"
                                                wire:confirm="{{ __('Hide this page? Only its owner will see it, and it takes no new gifts.') }}"
                                                class="{{ $iconAction }} text-destructive hover:bg-destructive/10"
                                                aria-label="{{ __('Hide') }}" title="{{ __('Hide') }}"><x-icon name="eye-slash" class="size-5" /></button>
                                        @endif
                                        @if ($fundraiser->status->canTransitionTo(FundraiserStatus::Closed))
                                            <button type="button" wire:click="changeStatus({{ $fundraiser->id }}, 'closed')"
                                                wire:confirm="{{ __('Close this page? It stays visible with its total, but takes no new gifts. This cannot be undone.') }}"
                                                class="{{ $iconAction }} text-muted-foreground hover:bg-canvas hover:text-foreground"
                                                aria-label="{{ __('Close page') }}" title="{{ __('Close page') }}"><x-icon name="flag" class="size-5" /></button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($this->fundraisers->hasPages())
                <nav class="flex items-center justify-between border-t border-border/60 px-4 py-3 sm:px-6" aria-label="{{ __('Pages') }}">
                    @if ($this->fundraisers->previousPageUrl())
                        <a href="{{ $this->fundraisers->previousPageUrl() }}" class="inline-flex min-h-11 items-center rounded-full border border-border px-4 text-sm font-semibold hover:bg-muted">{{ __('Previous') }}</a>
                    @else
                        <span></span>
                    @endif
                    @if ($this->fundraisers->nextPageUrl())
                        <a href="{{ $this->fundraisers->nextPageUrl() }}" class="inline-flex min-h-11 items-center rounded-full border border-border px-4 text-sm font-semibold hover:bg-muted">{{ __('Next') }}</a>
                    @endif
                </nav>
            @endif
        @endif
    </section>
</div>
