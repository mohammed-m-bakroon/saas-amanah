{{-- Week 8: background jobs from Horizon's records (App\Domain\Platform\QueueOverview), on /admin/health. --}}
<x-card class="mt-6" :heading="__('Background jobs')" :description="__('Receipts, exports and Stripe donation events, as Horizon sees them.')" :padded="false">
    <x-slot:actions>
        <a href="{{ route('horizon.index') }}" class="inline-flex min-h-11 items-center gap-2 rounded-xl px-3 text-sm font-semibold text-primary-ink hover:bg-muted">
            <x-icon name="external" class="size-4" />{{ __('Open queue dashboard') }}
        </a>
    </x-slot:actions>

    @if (! $queue['reachable'])
        <p class="p-5 text-sm text-destructive">{{ __('Horizon\'s records could not be read. Check Redis.') }}</p>
    @else
        <dl class="grid grid-cols-2 divide-border border-b border-border sm:grid-cols-4 sm:divide-x sm:rtl:divide-x-reverse">
            @foreach ([
                [__('Jobs per minute'), $queue['per_minute'], false],
                [__('Jobs in the last hour'), $queue['recent'], false],
                [__('Waiting'), $queue['pending'], false],
                [__('Failed (7 days)'), $queue['failed'], $queue['failed'] > 0],
            ] as [$label, $value, $alarming])
                <div class="px-5 py-4">
                    <dt class="text-sm text-muted-foreground">{{ $label }}</dt>
                    <dd @class(['mt-1 text-2xl font-semibold', 'text-destructive' => $alarming, 'text-foreground' => ! $alarming])>{{ number_format($value) }}</dd>
                </div>
            @endforeach
        </dl>

        <div class="grid lg:grid-cols-2 lg:divide-x lg:rtl:divide-x-reverse divide-border">
            <section aria-labelledby="failed-jobs-heading">
                <h3 id="failed-jobs-heading" class="border-b border-border bg-muted/60 px-5 py-2.5 text-sm font-semibold text-foreground">{{ __('Latest failed jobs') }}</h3>
                @forelse ($queue['failed_jobs'] as $job)
                    <div class="flex items-start gap-3 border-b border-border px-5 py-3 last:border-b-0">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium text-foreground" dir="ltr">{{ $job['name'] }}</p>
                            <p class="truncate text-sm text-muted-foreground" dir="ltr" title="{{ $job['error'] }}">{{ $job['error'] }}</p>
                            <p class="text-xs text-muted-foreground">{{ $job['at']?->diffForHumans() }}</p>
                        </div>
                        @if ($job['retried'])
                            <x-badge color="gray">{{ __('Retried') }}</x-badge>
                        @else
                            <form method="POST" action="{{ route('admin.health.retry', $job['id']) }}">
                                @csrf
                                <button type="submit" class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-border bg-card px-3 text-sm font-semibold text-foreground hover:bg-muted">
                                    <x-icon name="arrow-path" class="size-4" />{{ __('Retry') }}
                                </button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="px-5 py-4 text-sm text-muted-foreground">{{ __('No failed jobs in the last 7 days.') }}</p>
                @endforelse
            </section>

            <section aria-labelledby="recent-jobs-heading">
                <h3 id="recent-jobs-heading" class="border-b border-border bg-muted/60 px-5 py-2.5 text-sm font-semibold text-foreground">{{ __('Latest jobs') }}</h3>
                @forelse ($queue['recent_jobs'] as $job)
                    @php
                        [$color, $label] = match ($job['status']) {
                            'completed' => ['success', __('Done')],
                            'failed' => ['danger', __('Failed')],
                            'reserved' => ['primary', __('Running')],
                            default => ['gray', __('Waiting')],
                        };
                    @endphp
                    <div class="flex items-center gap-3 border-b border-border px-5 py-3 last:border-b-0">
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium text-foreground" dir="ltr">{{ $job['name'] }}</p>
                            <p class="text-xs text-muted-foreground">{{ $job['at']?->diffForHumans() ?? '—' }}</p>
                        </div>
                        <x-badge :color="$color">{{ $label }}</x-badge>
                    </div>
                @empty
                    <p class="px-5 py-4 text-sm text-muted-foreground">{{ __('No jobs in the last hour.') }}</p>
                @endforelse
            </section>
        </div>
    @endif
</x-card>
