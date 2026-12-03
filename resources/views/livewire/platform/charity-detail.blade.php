@php
    use App\Domain\Tenancy\Enums\TenantStatus;
    use App\Support\Money;
    use Illuminate\Support\Number;

    $tenant = $this->tenant;
    $details = $this->details;
    $locale = app()->getLocale();
    $plan = app(\App\Domain\Tenancy\TenantManager::class)->runAs($tenant, fn () => $tenant->currentPlan());
    $subscription = $details['subscription'];
    $card = 'rounded-xl border border-border bg-card shadow-sm';
    $row = 'flex justify-between gap-4 py-2 text-sm';
    $canSuspend = in_array($tenant->status, [TenantStatus::Active, TenantStatus::ReadOnly], true);
@endphp

<div class="space-y-6">
    <x-page-header :title="$tenant->name" :breadcrumbs="[route('admin.charities') => __('Charities'), $tenant->name]">
        <x-slot:actions>
            <x-badge :color="$tenant->status->color()">{{ $tenant->status->label() }}</x-badge>
        </x-slot:actions>
    </x-page-header>

    <div aria-live="polite">
        @if ($status)
            <p class="flex items-center gap-2 rounded-xl bg-success-bg p-3 text-sm font-medium text-success ring-1 ring-success/20" role="status">
                <x-icon name="check-circle" class="size-5" />{{ $status }}
            </p>
        @endif
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="{{ $card }} p-5" aria-labelledby="about-heading">
                <h2 id="about-heading" class="font-semibold text-foreground">{{ __('Charity') }}</h2>
                <dl class="mt-2 divide-y divide-border">
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Site') }}</dt>
                        <dd><a href="{{ $tenant->url() }}" dir="ltr" class="font-medium text-primary underline underline-offset-2 hover:text-primary-hover">{{ $tenant->subdomain }}.{{ config('tenancy.central_domain') }}</a></dd>
                    </div>
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Owners') }}</dt>
                        <dd class="text-end">
                            @forelse ($details['owners'] as $owner)
                                <p class="font-medium text-foreground">{{ $owner->name }} <span class="font-normal text-muted-foreground" dir="ltr">{{ $owner->email }}</span></p>
                            @empty
                                <span class="text-muted-foreground">—</span>
                            @endforelse
                        </dd>
                    </div>
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Members') }}</dt>
                        <dd class="font-medium text-foreground">{{ Number::format($details['members'], locale: $locale) }}</dd>
                    </div>
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Joined') }}</dt>
                        <dd class="font-medium text-foreground">{{ $tenant->created_at?->translatedFormat('j F Y') }}</dd>
                    </div>
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Setup finished') }}</dt>
                        <dd class="font-medium text-foreground">{{ $tenant->onboarded_at?->translatedFormat('j F Y') ?? __('Not yet') }}</dd>
                    </div>
                </dl>
            </section>

            <section class="{{ $card }} p-5" aria-labelledby="billing-heading">
                <h2 id="billing-heading" class="font-semibold text-foreground">{{ __('Plan and payments') }}</h2>
                <dl class="mt-2 divide-y divide-border">
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Plan') }}</dt>
                        <dd class="font-medium text-foreground">
                            {{ $plan?->name() ?? __('No plan') }}
                            @if ($plan !== null && ! $subscription?->valid())
                                <span class="text-muted-foreground">· {{ __('Trial ends :date', ['date' => $tenant->trial_ends_at?->translatedFormat('j M Y')]) }}</span>
                            @endif
                        </dd>
                    </div>
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Subscription') }}</dt>
                        <dd class="font-medium text-foreground" dir="ltr">{{ $subscription?->stripe_status ?? '—' }}</dd>
                    </div>
                    @if ($tenant->past_due_at)
                        <div class="{{ $row }}">
                            <dt class="text-muted-foreground">{{ __('Missing since') }}</dt>
                            <dd class="font-medium text-warning">{{ $tenant->past_due_at->translatedFormat('j M Y') }}</dd>
                        </div>
                    @endif
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Donations (Stripe)') }}</dt>
                        <dd class="font-medium text-foreground">{{ $tenant->acceptsDonations() ? __('Ready') : ($tenant->stripe_account_id ? __('Setup not finished') : __('Not connected')) }}</dd>
                    </div>
                </dl>
            </section>

            <section class="{{ $card }} p-5" aria-labelledby="numbers-heading">
                <h2 id="numbers-heading" class="font-semibold text-foreground">{{ __('Activity') }}</h2>
                <dl class="mt-2 divide-y divide-border">
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Campaigns') }}</dt>
                        <dd class="font-medium text-foreground">{{ __(':count (:published published)', ['count' => Number::format($details['campaigns'], locale: $locale), 'published' => Number::format($details['published'], locale: $locale)]) }}</dd>
                    </div>
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Donations') }}</dt>
                        <dd class="font-medium text-foreground">{{ Number::format($details['donations'], locale: $locale) }}</dd>
                    </div>
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Raised in total') }}</dt>
                        <dd class="font-medium text-foreground">{{ collect($details['totals'])->map(fn (int $total, string $currency) => Money::format($total, $currency))->implode(' · ') ?: '—' }}</dd>
                    </div>
                </dl>
            </section>
        </div>

        <section class="{{ $card }} h-fit p-5" aria-labelledby="access-heading">
            <h2 id="access-heading" class="font-semibold text-foreground">{{ __('Access') }}</h2>

            @if ($tenant->status === TenantStatus::Suspended)
                <p class="mt-2 text-sm text-foreground">{{ __('Suspended on :date.', ['date' => $tenant->suspended_at?->translatedFormat('j F Y, H:i')]) }}</p>
                <p class="mt-2 rounded-xl bg-canvas p-3 text-sm text-foreground">{{ $tenant->suspension_reason }}</p>
                <x-button type="button" class="mt-4 w-full" wire:click="reactivate" loading
                    wire:confirm="{{ __('Reactivate :charity? Its site and dashboard open again.', ['charity' => $tenant->name]) }}">
                    <x-icon name="arrow-path" class="size-5" />{{ __('Reactivate charity') }}
                </x-button>
            @elseif ($canSuspend)
                <p class="mt-2 text-sm text-muted-foreground">{{ __('Suspending closes the charity’s site, donation pages and dashboard at once. Nothing is deleted, and the Owners get an email with your reason.') }}</p>
                <form wire:submit="suspend" class="mt-4 space-y-3">
                    <x-form.textarea id="reason" wire:model="reason" :label="__('Reason (sent to the Owners)')" rows="4" required maxlength="{{ \App\Livewire\Platform\CharityDetail::REASON_MAX }}" />
                    <button type="submit" wire:loading.attr="disabled"
                        wire:confirm="{{ __('Suspend :charity now?', ['charity' => $tenant->name]) }}"
                        class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-lg bg-destructive px-4 py-2 text-sm font-semibold text-white transition-colors duration-150 hover:bg-destructive/90 disabled:opacity-60">
                        <x-icon name="warning" class="size-5" />{{ __('Suspend charity') }}
                    </button>
                </form>
            @else
                <p class="mt-2 text-sm text-muted-foreground">{{ __('This charity has not verified its email yet, so there is nothing to suspend.') }}</p>
            @endif
        </section>
    </div>
</div>
