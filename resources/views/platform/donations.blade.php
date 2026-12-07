@php
    use App\Support\Money;
    use Illuminate\Support\Number;

    $locale = app()->getLocale();
    $pageLink = 'inline-flex min-h-11 items-center rounded-xl border border-border bg-card px-4 text-sm font-medium text-foreground transition-colors duration-150 hover:bg-muted';
    $th = 'px-5 py-3 text-start text-xs font-semibold text-muted-foreground';
@endphp
<x-layouts.admin :title="__('Donations')">
    <x-page-header :title="__('Donations')" :description="__('Gifts to every charity, paid straight to their own Stripe accounts.')" />

    <div class="grid gap-6 lg:grid-cols-3">
        <x-card :heading="__('Last 30 days')">
            @if ($totals === [])
                <p class="text-sm text-muted-foreground">{{ __('No donations yet.') }}</p>
            @else
                <dl class="space-y-3">
                    @foreach ($totals as $currency => $total)
                        <div class="flex items-center justify-between gap-4 rounded-xl bg-muted/60 px-4 py-3">
                            <dt class="text-sm font-medium text-muted-foreground" dir="ltr">{{ $currency }}</dt>
                            <dd class="text-lg font-semibold text-foreground">{{ Money::format($total, $currency) }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif
        </x-card>

        <x-card :heading="__('Top charities, last 30 days')" :padded="false" class="lg:col-span-2">
            @if ($topCharities->isEmpty())
                <p class="px-5 py-6 text-sm text-muted-foreground">{{ __('No donations in the last 30 days yet.') }}</p>
            @else
                <ol class="divide-y divide-border">
                    @foreach ($topCharities as $row)
                        <li class="flex items-center gap-3 px-5 py-3">
                            <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/10 text-sm font-bold text-primary-hover">{{ Number::format($loop->iteration, locale: $locale) }}</span>
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('admin.charities.show', $row['tenant']) }}" class="block truncate text-sm font-medium text-foreground hover:underline">{{ $row['tenant']->name }}</a>
                                <p class="text-xs text-muted-foreground">{{ trans_choice(':count gift|:count gifts', $row['gifts']) }}</p>
                            </div>
                            <p class="shrink-0 text-sm font-semibold text-foreground">{{ Money::format($row['total'], $row['currency']) }}</p>
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-card>

        <x-card :heading="__('Latest donations')" :padded="false" class="lg:col-span-3">
            @if ($donations->isEmpty())
                <p class="px-5 py-8 text-center text-sm text-muted-foreground">{{ __('Donations appear here as soon as someone gives.') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[44rem]">
                        <thead class="border-b border-border bg-muted/60">
                            <tr>
                                <th scope="col" class="{{ $th }}">{{ __('Donor') }}</th>
                                <th scope="col" class="{{ $th }}">{{ __('Charity') }}</th>
                                <th scope="col" class="{{ $th }}">{{ __('Campaign') }}</th>
                                <th scope="col" class="{{ $th }}">{{ __('Date') }}</th>
                                <th scope="col" class="{{ $th }} text-end">{{ __('Amount') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border text-sm">
                            @foreach ($donations as $donation)
                                <tr class="transition-colors duration-75 hover:bg-muted/40">
                                    <td class="px-5 py-3 text-foreground">
                                        {{ $donation->publicName() }}
                                        @if ($donation->recurring_donation_id)
                                            <x-badge color="primary" class="ms-1">{{ __('Monthly') }}</x-badge>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3">
                                        @if ($donation->tenant)
                                            <a href="{{ route('admin.charities.show', $donation->tenant) }}" class="font-medium text-foreground hover:underline">{{ $donation->tenant->name }}</a>
                                        @endif
                                    </td>
                                    <td class="max-w-56 truncate px-5 py-3 text-muted-foreground">{{ $donation->campaign?->title ?? '—' }}</td>
                                    <td class="whitespace-nowrap px-5 py-3 text-muted-foreground">
                                        <time datetime="{{ $donation->paid_at->toIso8601String() }}" title="{{ $donation->paid_at->translatedFormat('j F Y, H:i') }}">{{ $donation->paid_at->diffForHumans() }}</time>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3 text-end font-semibold text-foreground">{{ Money::format($donation->amount, $donation->currency) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($donations->hasPages())
                    <nav class="flex items-center justify-between gap-3 border-t border-border px-4 py-3 sm:px-6" aria-label="{{ __('Pages') }}">
                        @if ($donations->previousPageUrl())
                            <a href="{{ $donations->previousPageUrl() }}" class="{{ $pageLink }}">{{ __('Previous') }}</a>
                        @else
                            <span></span>
                        @endif
                        @if ($donations->nextPageUrl())
                            <a href="{{ $donations->nextPageUrl() }}" class="{{ $pageLink }}">{{ __('Next') }}</a>
                        @endif
                    </nav>
                @endif
            @endif
        </x-card>
    </div>
</x-layouts.admin>
