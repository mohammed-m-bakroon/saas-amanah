@php
    $toneClasses = [
        'success' => 'bg-success-bg text-success ring-success/20',
        'warning' => 'bg-warning-bg text-warning ring-warning/20',
        'primary' => 'bg-primary/10 text-primary-ink ring-primary-ink/20',
    ];
@endphp

<div class="max-w-4xl space-y-8">
    <x-page-header :title="__('Payments')" :description="__('Where your donations are paid. Payments are handled securely by Stripe.')">
        @if ($state['key'] === 'ready')
            <x-slot:actions>
                <a href="https://dashboard.stripe.com/" target="_blank" rel="noopener"
                    class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-card px-4 py-2 text-sm font-semibold text-foreground ring-1 ring-input transition-colors duration-150 hover:bg-muted">
                    {{ __('Open Stripe Dashboard') }}
                    <x-icon name="external" class="size-4" />
                    <span class="sr-only">{{ __('(opens in a new tab)') }}</span>
                </a>
            </x-slot:actions>
        @endif
    </x-page-header>

    @if ($linkExpired && $state['key'] !== 'ready')
        <p class="flex items-center gap-2 rounded-2xl bg-info/10 p-3 text-sm font-medium text-info ring-1 ring-info/20" role="status">
            <x-icon name="info" class="size-5" />{{ __('The setup link expired. Click the button below to continue.') }}
        </p>
    @endif

    @if ($error)
        <p class="flex items-center gap-2 rounded-2xl bg-destructive/10 p-3 text-sm font-medium text-destructive ring-1 ring-destructive/20" role="alert">
            <x-icon name="warning" class="size-5" />{{ $error }}
        </p>
    @endif

    {{-- Where the connection stands --}}
    <section class="rounded-xl p-5 ring-1 {{ $toneClasses[$state['tone']] }}" aria-labelledby="payments-status">
        <div class="flex items-start gap-4">
            <x-icon :name="$state['icon']" class="mt-0.5 size-6 shrink-0" />
            <div>
                <h2 id="payments-status" class="font-semibold">{{ $state['title'] }}</h2>
                <p class="mt-1 text-sm text-foreground">{{ $state['body'] }}</p>
            </div>
        </div>
        @if ($state['button'])
            <div class="mt-4 ps-10">
                <x-button type="button" variant="primary" wire:click="connect" loading wire:target="connect">
                    {{ $state['button'] }}
                </x-button>
            </div>
        @endif
    </section>

    {{-- How donations work --}}
    <section class="rounded-3xl border border-border/60 bg-card p-5 shadow-soft" aria-labelledby="how-heading">
        <h2 id="how-heading" class="text-lg font-semibold text-foreground">{{ __('How donations work') }}</h2>
        <ul class="mt-3 space-y-3 text-sm text-foreground">
            @foreach ([
                __('Donors pay on your campaign pages. The money goes straight to your Stripe account, never through Amanah.'),
                __('Amanah takes no fee from donations. Stripe charges its usual card processing fee.'),
                __('Refunds, payouts to your bank and reports are in your own Stripe Dashboard.'),
            ] as $point)
                <li class="flex items-start gap-3">
                    <x-icon name="check-circle" class="mt-0.5 size-5 shrink-0 text-success" />
                    <span>{{ $point }}</span>
                </li>
            @endforeach
        </ul>
    </section>
</div>
