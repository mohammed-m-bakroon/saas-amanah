@php
    use App\Domain\Tenancy\Enums\TenantStatus;
    use App\Support\Money;
    use Illuminate\Support\Number;

    /** @var \App\Domain\Platform\PlatformMetrics $metrics */
    $locale = app()->getLocale();
    $card = 'rounded-xl border border-border bg-card shadow-sm';
    $sectionLink = 'inline-flex min-h-11 items-center text-sm font-medium text-primary underline underline-offset-2 hover:text-primary-hover';
    $readOnly = $metrics->charitiesByStatus[TenantStatus::ReadOnly->value] ?? 0;
    $suspended = $metrics->charitiesByStatus[TenantStatus::Suspended->value] ?? 0;

    $cards = [
        [
            'label' => __('Monthly recurring revenue'), 'icon' => 'banknotes',
            'value' => Money::format($metrics->mrr, $metrics->currency),
            'note' => trans_choice(':count paying charity|:count paying charities', $metrics->paying)
                .($metrics->mrrEstimated ? ' · '.__('estimated: Stripe could not be reached') : ''),
        ],
        [
            'label' => __('Charities'), 'icon' => 'building',
            'value' => Number::format($metrics->charityCount, locale: $locale),
            'note' => trans_choice(':count new in the last 30 days|:count new in the last 30 days', $metrics->newCharities),
        ],
        [
            'label' => __('On free trial'), 'icon' => 'clock',
            'value' => Number::format($metrics->onTrial, locale: $locale),
            'note' => __('No subscription yet'),
        ],
        [
            'label' => __('Payments missing'), 'icon' => 'warning',
            'value' => Number::format($metrics->pastDue->count(), locale: $locale),
            'note' => __(':readonly read-only · :suspended suspended', [
                'readonly' => Number::format($readOnly, locale: $locale),
                'suspended' => Number::format($suspended, locale: $locale),
            ]),
        ],
    ];
@endphp
<x-layouts.admin :title="__('Overview')">
    <x-page-header :title="__('Platform overview')" :description="__('Every charity on Amanah at a glance.')" />

    <dl class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($cards as $stat)
            <div class="{{ $card }} flex flex-col">
                <div class="flex items-start justify-between gap-3 p-4">
                    <div class="min-w-0">
                        <dt class="text-sm text-muted-foreground">{{ $stat['label'] }}</dt>
                        <dd class="mt-1 truncate text-2xl font-bold text-foreground">{{ $stat['value'] }}</dd>
                    </div>
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary-hover"><x-icon :name="$stat['icon']" /></span>
                </div>
                <dd class="mt-auto border-t border-border px-4 py-2.5 text-xs text-muted-foreground">{{ $stat['note'] }}</dd>
            </div>
        @endforeach
    </dl>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <section class="{{ $card }} overflow-hidden lg:col-span-2" aria-labelledby="past-due-heading">
            <div class="border-b border-border px-5 py-3">
                <h2 id="past-due-heading" class="font-semibold text-foreground">{{ __('Past-due subscriptions') }}</h2>
                <p class="text-sm text-muted-foreground">{{ __('A charity becomes read-only :days days after its payment first failed.', ['days' => config('billing.grace_days')]) }}</p>
            </div>

            @if ($metrics->pastDue->isEmpty())
                <div class="flex items-center gap-3 p-5">
                    <x-icon name="check-circle" class="size-6 text-success" />
                    <p class="text-sm text-foreground">{{ __('Every subscription is paid.') }}</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-start text-sm">
                        <thead class="bg-muted/60 text-xs text-muted-foreground">
                            <tr>
                                <th scope="col" class="px-5 py-3 text-start font-medium">{{ __('Charity') }}</th>
                                <th scope="col" class="px-5 py-3 text-start font-medium">{{ __('Plan') }}</th>
                                <th scope="col" class="px-5 py-3 text-start font-medium">{{ __('Missing since') }}</th>
                                <th scope="col" class="px-5 py-3 text-start font-medium">{{ __('Access') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @foreach ($metrics->pastDue as $row)
                                <tr>
                                    <td class="px-5 py-3">
                                        <a href="{{ route('admin.charities.show', $row['tenant']) }}" class="font-medium text-foreground underline-offset-2 hover:underline">{{ $row['tenant']->name }}</a>
                                        <p class="text-xs text-muted-foreground" dir="ltr">{{ $row['tenant']->subdomain }}</p>
                                    </td>
                                    <td class="px-5 py-3">{{ $row['plan']?->name() ?? '—' }}</td>
                                    <td class="px-5 py-3">
                                        {{ $row['since']?->translatedFormat('j M Y') ?? '—' }}
                                        @if ($row['graceEndsAt']?->isFuture())
                                            <p class="text-xs text-muted-foreground">{{ __('Read-only on :date', ['date' => $row['graceEndsAt']->translatedFormat('j M Y')]) }}</p>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3"><x-badge :color="$row['tenant']->status->color()">{{ $row['tenant']->status->label() }}</x-badge></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <div class="space-y-6">
            <section class="{{ $card }} p-5" aria-labelledby="volume-heading">
                <h2 id="volume-heading" class="font-semibold text-foreground">{{ __('Donations, last 30 days') }}</h2>
                <p class="text-sm text-muted-foreground">{{ __('Paid straight to the charities’ own Stripe accounts.') }}</p>
                @if ($metrics->donations === [])
                    <p class="mt-4 text-sm text-muted-foreground">{{ __('No donations yet.') }}</p>
                @else
                    <dl class="mt-4 space-y-2">
                        @foreach ($metrics->donations as $currency => $total)
                            <div class="flex justify-between gap-4 text-sm">
                                <dt class="text-muted-foreground" dir="ltr">{{ $currency }}</dt>
                                <dd class="font-semibold text-foreground">{{ Money::format($total, $currency) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif
            </section>

            <section class="{{ $card }} overflow-hidden" aria-labelledby="newest-heading">
                <div class="flex items-center justify-between gap-4 border-b border-border px-5 py-3">
                    <h2 id="newest-heading" class="font-semibold text-foreground">{{ __('Newest charities') }}</h2>
                    <a href="{{ route('admin.charities') }}" class="{{ $sectionLink }}">{{ __('See all') }}</a>
                </div>
                <ul class="divide-y divide-border">
                    @forelse ($newest as $tenant)
                        <li class="flex items-center justify-between gap-3 px-5 py-3">
                            <div class="min-w-0">
                                <a href="{{ route('admin.charities.show', $tenant) }}" class="block truncate text-sm font-medium text-foreground hover:underline">{{ $tenant->name }}</a>
                                <p class="text-xs text-muted-foreground">{{ $tenant->created_at?->diffForHumans() }}</p>
                            </div>
                            <x-badge :color="$tenant->status->color()">{{ $tenant->status->label() }}</x-badge>
                        </li>
                    @empty
                        <li class="px-5 py-4 text-sm text-muted-foreground">{{ __('No charities yet.') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
</x-layouts.admin>
