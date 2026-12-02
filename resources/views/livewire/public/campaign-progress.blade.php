@php
    use App\Support\Money;
    use Illuminate\Support\Number;

    $percent = $campaign->progressPercent();
@endphp
<div wire:poll.15s.visible aria-live="polite">
    <p class="text-3xl font-bold text-foreground">{{ Money::format($campaign->raised_amount, $campaign->currency) }}</p>
    <p class="text-muted-foreground">{{ __('raised of :goal', ['goal' => Money::format($campaign->goal_amount, $campaign->currency)]) }}</p>
    <div class="mt-4 flex items-center gap-3">
        <x-progress-bar class="h-3" fill="bg-[var(--brand-primary)]" :value="$percent" :label="__('Donations raised')" />
        <span class="shrink-0 font-semibold text-foreground">{{ Number::percentage($percent, locale: app()->getLocale()) }}</span>
    </div>
</div>
