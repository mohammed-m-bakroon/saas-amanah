@php
    use App\Support\Money;
    use Illuminate\Support\Number;

    $locale = app()->getLocale();
@endphp
{{-- Hero copy on the photo or the green band (white text): headline, intro, and the real all-time totals. --}}
<div class="max-w-2xl">
    <h1 class="text-4xl font-black leading-tight tracking-tight sm:text-6xl sm:leading-none">{{ $headline !== '' ? $headline : $tenant->name }}</h1>
    @if ($intro !== '')
        <p class="mt-4 text-lg leading-relaxed opacity-90 sm:text-xl">{{ $intro }}</p>
    @elseif ($campaigns->isNotEmpty())
        <p class="mt-4 text-lg opacity-90">{{ $campaignCount }}</p>
    @endif

    {{-- Every number comes from recorded donations, shown only once there are gifts. --}}
    @if ($totals['gifts'] > 0)
        <dl class="mt-8 flex flex-wrap gap-x-8 gap-y-4">
            <div class="border-s-2 border-gold ps-4">
                <dt class="text-sm opacity-80">{{ __('Raised so far') }}</dt>
                <dd class="text-2xl font-bold sm:text-3xl">{{ Money::format($totals['amount'], $totals['currency']) }}</dd>
            </div>
            <div class="border-s-2 border-white/30 ps-4">
                <dt class="text-sm opacity-80">{{ __('Donors') }}</dt>
                <dd class="text-2xl font-bold sm:text-3xl">{{ Number::format($totals['donors'], locale: $locale) }}</dd>
            </div>
            <div class="border-s-2 border-white/30 ps-4">
                @if ($completedCount > 0)
                    <dt class="text-sm opacity-80">{{ __('Campaigns completed') }}</dt>
                    <dd class="text-2xl font-bold sm:text-3xl">{{ Number::format($completedCount, locale: $locale) }}</dd>
                @else
                    <dt class="text-sm opacity-80">{{ __('Gifts received') }}</dt>
                    <dd class="text-2xl font-bold sm:text-3xl">{{ Number::format($totals['gifts'], locale: $locale) }}</dd>
                @endif
            </div>
        </dl>
    @endif

    @if ($showCampaignsLink)
        <a href="#campaigns" class="mt-8 inline-flex min-h-12 items-center gap-2 rounded-full border border-white/40 px-6 py-3 font-semibold text-white transition-colors duration-150 hover:bg-white/10 focus-visible:outline-white">
            {{ __('See all campaigns') }}<x-icon name="chevron-down" class="size-5" />
        </a>
    @endif
</div>
