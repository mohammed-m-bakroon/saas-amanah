@php
    $th = 'px-4 py-3 text-start text-xs font-semibold text-muted-foreground';
    $td = 'px-4 py-3 text-sm';
    $pageButton = 'inline-flex min-h-11 items-center gap-1 rounded-lg border border-border bg-card px-4 text-sm font-medium text-foreground transition-colors duration-150 hover:bg-canvas';
    $donors = $this->donors;
@endphp

<div class="space-y-4">
    <div aria-live="polite">
        @if ($status)
            <p class="flex items-center gap-2 rounded-xl bg-success-bg p-3 text-sm font-medium text-success ring-1 ring-success/20" role="status">
                <x-icon name="check-circle" class="size-5" />{{ $status }}
            </p>
        @endif
    </div>

    <section class="overflow-hidden rounded-2xl bg-card ring-1 ring-foreground/5" aria-labelledby="donors-heading">
        <div class="flex flex-wrap items-center justify-between gap-4 p-4 sm:px-6 sm:py-5">
            <div>
                <h1 id="donors-heading" class="text-xl font-bold text-foreground">{{ __('Donors') }}</h1>
                <p class="mt-0.5 text-sm text-muted-foreground">{{ __('Everyone who gave to your charity, latest gift first.') }}</p>
            </div>

            <div class="relative w-full sm:w-72">
                <label for="donor-search" class="sr-only">{{ __('Search donors') }}</label>
                <x-icon name="search" class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                <input id="donor-search" type="search" wire:model.live.debounce.400ms="search" placeholder="{{ __('Search by name or email…') }}" autocomplete="off"
                    class="block min-h-11 w-full rounded-lg border border-border bg-card pe-3 ps-9 text-sm text-foreground placeholder:text-muted-foreground focus:border-input">
            </div>
        </div>

        @if (trim($search) !== '')
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-canvas/60 px-4 py-2 sm:px-6">
                <p class="text-sm text-foreground" role="status">{{ __('Donors matching “:search”', ['search' => trim($search)]) }}</p>
                <button type="button" wire:click="clearSearch" class="inline-flex min-h-11 items-center text-sm font-medium text-primary underline underline-offset-2 hover:text-primary-hover">{{ __('Clear search') }}</button>
            </div>
        @endif

        @if ($donors->isEmpty())
            <div class="flex flex-col items-center border-t border-border px-6 py-16 text-center">
                <span class="flex size-12 items-center justify-center rounded-full bg-primary/10 text-primary-hover"><x-icon name="heart" class="size-6" /></span>
                @if (trim($search) !== '')
                    <h2 class="mt-3 font-semibold text-foreground">{{ __('No donors match your search') }}</h2>
                @else
                    <h2 class="mt-3 font-semibold text-foreground">{{ __('No donors yet') }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground">{{ __('People who give to your campaigns appear here.') }}</p>
                @endif
            </div>
        @else
            <div class="overflow-x-auto border-t border-border">
                <table class="w-full min-w-[44rem]">
                    <thead class="border-b border-border bg-canvas/70">
                        <tr>
                            <th scope="col" class="{{ $th }} sm:ps-6">{{ __('Donor') }}</th>
                            <th scope="col" class="{{ $th }}">{{ __('Gifts') }}</th>
                            <th scope="col" class="{{ $th }}">{{ __('Total given') }}</th>
                            <th scope="col" class="{{ $th }} sm:pe-6">{{ __('Last gift') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @foreach ($donors as $donor)
                            @php($summary = $this->summaries[$donor->id] ?? ['totals' => [], 'anonymous' => false])
                            <tr wire:key="donor-{{ $donor->id }}" class="transition-colors duration-75 hover:bg-canvas/50">
                                <td class="{{ $td }} sm:ps-6">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="font-medium text-foreground">{{ $donor->name ?? __('Name not given') }}</p>
                                        @if ($summary['anonymous'])
                                            <x-badge color="gray">{{ __('Anonymous in public') }}</x-badge>
                                        @endif
                                    </div>
                                    <p class="text-muted-foreground" dir="ltr">{{ $donor->email }}</p>
                                </td>
                                <td class="{{ $td }} text-foreground">{{ \Illuminate\Support\Number::format($donor->donations_count, locale: app()->getLocale()) }}</td>
                                <td class="{{ $td }} font-medium text-foreground">{{ implode(' · ', $summary['totals']) ?: '—' }}</td>
                                <td class="{{ $td }} whitespace-nowrap text-muted-foreground sm:pe-6">{{ $donor->last_donated_at?->translatedFormat('j M Y') ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($donors->hasPages())
                <nav class="flex items-center justify-between gap-3 border-t border-border px-4 py-3 sm:px-6" aria-label="{{ __('Pages') }}">
                    @if ($donors->previousCursor())
                        <button type="button" wire:click="showPage('{{ $donors->previousCursor()->encode() }}')" class="{{ $pageButton }}">{{ __('Previous') }}</button>
                    @else
                        <span></span>
                    @endif
                    @if ($donors->nextCursor())
                        <button type="button" wire:click="showPage('{{ $donors->nextCursor()->encode() }}')" class="{{ $pageButton }}">{{ __('Next') }}</button>
                    @endif
                </nav>
            @endif
        @endif
    </section>

    {{-- FR-21 --}}
    <section class="rounded-2xl bg-card p-4 ring-1 ring-foreground/5 sm:p-6" aria-labelledby="export-heading">
        <h2 id="export-heading" class="font-semibold text-foreground">{{ __('Export donations') }}</h2>
        <p class="mt-0.5 text-sm text-muted-foreground">{{ __('A CSV file (opens in Excel) with every donation between two dates. We email you a link when it is ready.') }}</p>

        <form wire:submit="export" class="mt-4 flex flex-wrap items-start gap-4" novalidate>
            <x-form.input id="export-from" type="date" :label="__('From')" wire:model="from" required wrapper-class="w-full sm:w-48" />
            <x-form.input id="export-to" type="date" :label="__('To')" wire:model="to" required wrapper-class="w-full sm:w-48" />
            <div class="w-full sm:w-auto sm:pt-7">
                <x-button type="submit" variant="primary" loading class="w-full sm:w-auto">
                    <x-icon name="arrow-down-tray" class="size-5" />
                    {{ __('Export CSV') }}
                </x-button>
            </div>
        </form>
    </section>
</div>
