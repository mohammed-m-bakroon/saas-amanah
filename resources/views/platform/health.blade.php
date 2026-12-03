@php
    use App\Domain\Platform\SystemHealth;

    [$bannerTone, $bannerIcon, $bannerText] = match ($overall) {
        SystemHealth::PROBLEM => ['border-destructive/25 bg-destructive/5 text-destructive', 'warning', __('Something needs fixing now.')],
        SystemHealth::WARNING => ['border-warning/30 bg-warning-bg text-warning', 'clock', __('Mostly fine, but something needs a look.')],
        default => ['border-success/20 bg-success-bg text-success', 'check-circle', __('Everything is working.')],
    };
@endphp
<x-layouts.admin :title="__('System health')">
    <x-page-header :title="__('System health')" :description="__('The background work behind donations, receipts and billing.')">
        <x-slot:actions>
            <a href="{{ route('admin.health') }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-border bg-card px-4 text-sm font-semibold text-foreground transition-colors duration-150 hover:bg-muted">
                <x-icon name="arrow-path" class="size-5" />{{ __('Check again') }}
            </a>
        </x-slot:actions>
    </x-page-header>

    <p class="mb-6 flex items-center gap-3 rounded-xl border p-4 text-sm font-semibold {{ $bannerTone }}" role="status">
        <x-icon :name="$bannerIcon" class="size-6 shrink-0" />{{ $bannerText }}
    </p>

    <x-card :padded="false">
        <ul class="divide-y divide-border">
            @foreach ($checks as $check)
                <li class="flex flex-wrap items-start gap-x-4 gap-y-2 px-5 py-4">
                    <div class="min-w-0 flex-1">
                        <p class="font-medium text-foreground">{{ $check['label'] }}</p>
                        <p class="text-sm text-muted-foreground">{{ $check['value'] }}</p>
                        @if ($check['help'])
                            <p class="mt-2 rounded-lg bg-muted/60 px-3 py-2 text-sm text-foreground">{{ $check['help'] }}</p>
                        @endif
                    </div>
                    <x-health-status :status="$check['status']" />
                </li>
            @endforeach
        </ul>
    </x-card>
</x-layouts.admin>
