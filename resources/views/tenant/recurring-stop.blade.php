@php
    use App\Support\Money;

    $replace = [
        'amount' => Money::format($recurring->amount, $recurring->currency),
        'charity' => $tenant->name,
        'campaign' => $campaign?->title,
    ];
@endphp
<x-layouts.public :title="__('Your monthly gift')">
    <div class="mx-auto max-w-xl">
        <div class="rounded-2xl border border-border bg-card p-6 shadow-sm sm:p-8">
            <h1 class="text-2xl font-bold text-foreground sm:text-3xl">{{ __('Your monthly gift') }}</h1>

            @if (session('status') === 'stopped')
                <p class="mt-4 flex items-start gap-2 rounded-xl bg-success-bg p-4 text-foreground" role="status">
                    <x-icon name="check-circle" class="mt-0.5 size-5 shrink-0 text-success" />
                    <span>{{ __('Your monthly gift is stopped. You will not be charged again. Thank you for everything you gave.') }}</span>
                </p>
            @elseif (! $recurring->isActive())
                <p class="mt-4 rounded-xl bg-muted p-4 text-foreground" role="status">
                    {{ __('This monthly gift was already stopped. You will not be charged again.') }}
                </p>
            @else
                <p class="mt-4 text-lg text-foreground">
                    {{ __('You give :amount every month to “:campaign” of :charity.', $replace) }}
                </p>

                @error('stop')
                    <p class="mt-4 rounded-xl bg-destructive/10 p-3 text-sm font-medium text-destructive ring-1 ring-destructive/20" role="alert">{{ $message }}</p>
                @enderror

                <form method="POST" action="{{ $recurring->stopUrl() }}" class="mt-6">
                    @csrf
                    <button type="submit" class="inline-flex min-h-12 w-full items-center justify-center rounded-xl border border-destructive/30 bg-card px-6 py-3 font-semibold text-destructive transition-colors duration-150 hover:bg-destructive/10">
                        {{ __('Stop my monthly gift') }}
                    </button>
                </form>
                <p class="mt-3 text-sm text-muted-foreground">{{ __('Stopping takes effect right away. Gifts already made stay with the charity.') }}</p>
            @endif

            <a href="{{ $tenant->url() }}" class="mt-6 inline-flex min-h-11 items-center text-sm font-medium text-muted-foreground underline underline-offset-4 hover:text-foreground">
                {{ __('Visit :charity', ['charity' => $tenant->name]) }}
            </a>
        </div>
    </div>
</x-layouts.public>
