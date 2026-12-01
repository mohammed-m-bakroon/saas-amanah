@php
    $toneClasses = [
        'success' => 'bg-success-bg text-success ring-success/20',
        'warning' => 'bg-warning-bg text-warning ring-warning/20',
        'danger' => 'bg-destructive/10 text-destructive ring-destructive/20',
        'primary' => 'bg-primary/10 text-primary-hover ring-primary/20',
    ];
    $hasSubscription = $this->activeSubscription !== null;
    $perInterval = $selectedInterval === \App\Domain\Billing\Enums\BillingInterval::Yearly ? __('per year') : __('per month');
    $limitText = function (?int $limit, string $one, string $unlimited): string {
        return $limit === null ? __($unlimited) : trans_choice($one, $limit);
    };
@endphp

<div class="max-w-5xl space-y-8">
    <x-page-header :title="__('Billing')" :description="__('Your Amanah plan and payments. Payments are handled securely by Stripe.')">
        @if ($hasSubscription || $this->tenant->hasStripeId())
            <x-slot:actions>
                <x-button type="button" variant="secondary" wire:click="manage" loading wire:target="manage">
                    <x-icon name="credit-card" class="size-5" />
                    {{ __('Manage subscription') }}
                </x-button>
            </x-slot:actions>
        @endif
    </x-page-header>

    @if ($justSubscribed && ! $hasSubscription)
        <p class="flex items-center gap-2 rounded-lg bg-success-bg p-3 text-sm font-medium text-success ring-1 ring-success/20" role="status">
            <x-icon name="check-circle" class="size-5" />{{ __('Thank you! Your payment went through. Your plan appears here in a moment — refresh the page if it does not.') }}
        </p>
    @endif

    @if ($error)
        <p class="flex items-center gap-2 rounded-lg bg-destructive/10 p-3 text-sm font-medium text-destructive ring-1 ring-destructive/20" role="alert">
            <x-icon name="warning" class="size-5" />{{ $error }}
        </p>
    @endif

    {{-- Where the charity stands --}}
    <section class="flex items-start gap-4 rounded-xl p-5 ring-1 {{ $toneClasses[$summary['tone']] }}" aria-labelledby="billing-status">
        <x-icon :name="$summary['icon']" class="mt-0.5 size-6 shrink-0" />
        <div>
            <h2 id="billing-status" class="font-semibold">{{ $summary['title'] }}</h2>
            <p class="mt-1 text-sm text-foreground">{{ $summary['body'] }}</p>
        </div>
    </section>

    {{-- Plans --}}
    <section aria-labelledby="plans-heading" class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2 id="plans-heading" class="text-lg font-semibold text-foreground">{{ __('Plans') }}</h2>
                <p class="text-sm text-muted-foreground">{{ __('Every plan includes your donation site, Arabic and English, and unlimited donors.') }}</p>
            </div>

            <div class="inline-flex rounded-lg bg-card p-1 shadow-sm ring-1 ring-foreground/5" role="radiogroup" aria-label="{{ __('Billing period') }}">
                @foreach (\App\Domain\Billing\Enums\BillingInterval::cases() as $option)
                    @php($checked = $selectedInterval === $option)
                    <button type="button" role="radio" aria-checked="{{ $checked ? 'true' : 'false' }}"
                        wire:click="$set('interval', '{{ $option->value }}')"
                        @class([
                            'inline-flex min-h-11 items-center gap-2 rounded-md px-4 text-sm font-medium transition-colors duration-150',
                            'bg-primary text-on-primary' => $checked,
                            'text-muted-foreground hover:text-foreground' => ! $checked,
                        ])>
                        {{ $option->label() }}
                        @if ($option === \App\Domain\Billing\Enums\BillingInterval::Yearly && $monthsFree > 0)
                            <span @class(['rounded-full px-2 py-0.5 text-xs', 'bg-on-primary/20' => $checked, 'bg-success-bg text-success' => ! $checked])>
                                {{ trans_choice(':count month free|:count months free', $monthsFree) }}
                            </span>
                        @endif
                    </button>
                @endforeach
            </div>
        </div>

        <ul class="grid gap-4 md:grid-cols-3">
            @foreach ($plans as $plan)
                @php($isCurrent = $currentPlan?->key === $plan->key && $hasSubscription)
                <li wire:key="plan-{{ $plan->key }}" @class([
                    'flex flex-col rounded-xl bg-card p-6 shadow-sm',
                    'ring-2 ring-primary' => $isCurrent,
                    'ring-1 ring-foreground/5' => ! $isCurrent,
                ])>
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-base font-semibold text-foreground">{{ $plan->name() }}</h3>
                        @if ($isCurrent)
                            <x-badge color="primary" icon="check-circle">{{ __('Current plan') }}</x-badge>
                        @endif
                    </div>

                    <p class="mt-4">
                        <span class="text-3xl font-bold text-foreground">{{ $plan->formattedAmount($selectedInterval) }}</span>
                        <span class="text-sm text-muted-foreground">{{ $perInterval }}</span>
                    </p>

                    <ul class="mt-5 flex-1 space-y-2 text-sm text-foreground">
                        <li class="flex gap-2">
                            <x-icon name="check-circle" class="size-5 shrink-0 text-success" />
                            {{ $limitText($plan->limit('active_campaigns'), 'Up to :count active campaign|Up to :count active campaigns', 'Unlimited active campaigns') }}
                        </li>
                        <li class="flex gap-2">
                            <x-icon name="check-circle" class="size-5 shrink-0 text-success" />
                            {{ $limitText($plan->limit('team_members'), 'Up to :count team member|Up to :count team members', 'Unlimited team members') }}
                        </li>
                    </ul>

                    <div class="mt-6">
                        @if ($isCurrent)
                            <p class="text-center text-sm text-muted-foreground">{{ __('This is your plan.') }}</p>
                        @elseif ($hasSubscription)
                            <x-button type="button" variant="secondary" class="w-full" wire:click="manage" loading wire:target="manage">
                                {{ __('Switch to :plan', ['plan' => $plan->name()]) }}
                            </x-button>
                        @else
                            <x-button type="button" class="w-full" wire:click="choosePlan('{{ $plan->key }}')" loading wire:target="choosePlan('{{ $plan->key }}')">
                                {{ __('Choose :plan', ['plan' => $plan->name()]) }}
                            </x-button>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>

        <p class="text-sm text-muted-foreground">{{ __('You can change plan or cancel at any time.') }}</p>
    </section>
</div>
