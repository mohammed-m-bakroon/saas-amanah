@php
    use App\Support\Money;
    use Illuminate\Support\Number;

    $locale = app()->getLocale();
    $percent = $campaign->progressPercent();
    $daysLeft = $campaign->daysLeft();
@endphp
{{--
    The campaign's money panel (FR-13): the raised amount as the page's one big number, a thick bar in the
    charity's color, then the goal, gifts and time left. Refreshed while visible so a donor sees their gift arrive.
--}}
<div wire:poll.15s.visible aria-live="polite">
    <p class="text-4xl font-bold tracking-tight text-foreground sm:text-5xl">{{ Money::format($campaign->raised_amount, $campaign->currency) }}</p>
    <p class="mt-1 text-muted-foreground">{{ __('raised of :goal', ['goal' => Money::format($campaign->goal_amount, $campaign->currency)]) }}</p>

    <div class="mt-5">
        <x-progress-bar class="h-3.5" fill="bg-[var(--brand-primary)]" :value="$percent" :label="__('Donations raised')" />
    </div>

    <dl class="mt-5 grid grid-cols-3 gap-2 text-center">
        <div class="rounded-2xl bg-muted/70 px-2 py-3">
            <dt class="text-xs text-muted-foreground">{{ __('Reached') }}</dt>
            <dd class="mt-0.5 text-lg font-bold text-foreground">{{ Number::percentage($percent, locale: $locale) }}</dd>
        </div>
        <div class="rounded-2xl bg-muted/70 px-2 py-3">
            <dt class="text-xs text-muted-foreground">{{ __('Gifts') }}</dt>
            <dd class="mt-0.5 text-lg font-bold text-foreground">{{ Number::format($gifts, locale: $locale) }}</dd>
        </div>
        <div class="rounded-2xl bg-muted/70 px-2 py-3">
            <dt class="text-xs text-muted-foreground">{{ __('Days left') }}</dt>
            <dd class="mt-0.5 text-lg font-bold text-foreground">
                @if ($daysLeft !== null)
                    {{ Number::format($daysLeft, locale: $locale) }}
                @elseif ($campaign->isOpenForDonations())
                    <span class="text-sm font-semibold">{{ __('No end date') }}</span>
                @else
                    <span class="text-sm font-semibold">{{ __('Ended') }}</span>
                @endif
            </dd>
        </div>
    </dl>
</div>
