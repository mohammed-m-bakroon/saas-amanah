@php($stats = $site->stats())
@if ($stats !== [])
    <section aria-labelledby="impact-heading">
        <h2 id="impact-heading" class="sr-only">{{ __('Our impact') }}</h2>
        <dl @class([
            'grid gap-4 sm:gap-6',
            'sm:grid-cols-2' => count($stats) === 2,
            'sm:grid-cols-3' => count($stats) === 3,
        ])>
            @foreach ($stats as $stat)
                {{-- The brand color is a decorative rule only; the number stays in the high-contrast text color. --}}
                <div class="flex flex-col-reverse rounded-3xl border border-border/60 border-t-4 border-t-[var(--brand-primary)] bg-card p-6 shadow-soft">
                    <dt class="mt-1 text-base text-muted-foreground">{{ $stat['label'] }}</dt>
                    <dd class="text-4xl font-bold text-foreground" dir="auto">{{ $stat['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    </section>
@endif
