@php
    use App\Domain\Tenancy\Enums\TenantStatus;

    $th = 'px-4 py-3 text-start text-xs font-semibold text-muted-foreground';
    $td = 'px-4 py-3 text-sm';
    $charities = $this->charities;
    $filtered = trim($search) !== '' || $status !== '';
@endphp

<div>
<x-page-header :title="__('Charities')" :description="__('Every charity on Amanah, newest first.')">
    <x-slot:actions>
        {{-- Same filters as the list; a plain link so the browser downloads the file. --}}
        <a href="{{ route('admin.charities.export', array_filter(['search' => trim($search), 'status' => $status])) }}"
            class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-border bg-card px-4 text-sm font-semibold text-foreground transition-colors duration-150 hover:bg-muted">
            <x-icon name="arrow-down-tray" class="size-5" />{{ __('Export CSV') }}
        </a>
    </x-slot:actions>
</x-page-header>

<section class="overflow-hidden rounded-3xl border border-border/60 bg-card shadow-soft" aria-label="{{ __('Charities') }}">
    <div class="flex flex-wrap items-center gap-4 p-4">
        <div class="flex w-full flex-wrap gap-2">
            <div class="relative min-w-0 flex-1 sm:max-w-sm">
                <label for="charity-search" class="sr-only">{{ __('Search charities') }}</label>
                <x-icon name="search" class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                <input id="charity-search" type="search" wire:model.live.debounce.400ms="search" placeholder="{{ __('Name, subdomain or member email…') }}" autocomplete="off"
                    class="block min-h-11 w-full rounded-xl border border-border bg-card pe-3 ps-9 text-sm text-foreground placeholder:text-muted-foreground focus:border-input">
            </div>
            <label for="charity-status" class="sr-only">{{ __('Status') }}</label>
            <select id="charity-status" wire:model.live="status" class="block min-h-11 rounded-xl border border-border bg-card pe-8 text-sm text-foreground focus:border-input">
                <option value="">{{ __('All statuses') }}</option>
                @foreach (TenantStatus::cases() as $case)
                    <option value="{{ $case->value }}">{{ $case->label() }}</option>
                @endforeach
            </select>
        </div>
    </div>

    @if ($filtered)
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-muted/60 px-4 py-2 sm:px-6">
            <p class="text-sm text-foreground" role="status">{{ trans_choice(':count charity found|:count charities found', $charities->total()) }}</p>
            <button type="button" wire:click="clearFilters" class="inline-flex min-h-11 items-center text-sm font-medium text-primary-ink underline underline-offset-2 hover:text-primary-ink-hover">{{ __('Clear filters') }}</button>
        </div>
    @endif

    @if ($charities->isEmpty())
        <div class="flex flex-col items-center border-t border-border px-6 py-16 text-center">
            <span class="flex size-12 items-center justify-center rounded-full bg-primary/10 text-primary-ink"><x-icon name="building" class="size-6" /></span>
            <h2 class="mt-3 font-semibold text-foreground">{{ $filtered ? __('No charities match') : __('No charities yet') }}</h2>
        </div>
    @else
        <div class="overflow-x-auto border-t border-border">
            <table class="w-full min-w-[48rem]">
                <thead class="border-b border-border bg-muted/60">
                    <tr>
                        <th scope="col" class="{{ $th }} sm:ps-6">{{ __('Charity') }}</th>
                        <th scope="col" class="{{ $th }}">{{ __('Status') }}</th>
                        <th scope="col" class="{{ $th }}">{{ __('Plan') }}</th>
                        <th scope="col" class="{{ $th }}">{{ __('Members') }}</th>
                        <th scope="col" class="{{ $th }} sm:pe-6">{{ __('Joined') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @foreach ($charities as $charity)
                        @php($plan = $charity->currentPlan())
                        <tr wire:key="charity-{{ $charity->id }}" class="transition-colors duration-75 hover:bg-muted/40">
                            <td class="{{ $td }} sm:ps-6">
                                <div class="flex items-center gap-3">
                                    @if ($charity->logoUrl())
                                        <img src="{{ $charity->logoUrl() }}" alt="" width="36" height="36" class="size-9 shrink-0 rounded-xl border border-border bg-white object-contain p-0.5">
                                    @else
                                        <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-primary/10 font-bold text-primary-ink" aria-hidden="true">{{ mb_substr($charity->name, 0, 1) }}</span>
                                    @endif
                                    <div class="min-w-0">
                                        <a href="{{ route('admin.charities.show', $charity) }}" class="font-medium text-foreground underline-offset-2 hover:underline">{{ $charity->name }}</a>
                                        <p class="text-muted-foreground" dir="ltr">{{ $charity->subdomain }}.{{ config('tenancy.central_domain') }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="{{ $td }}"><x-badge :color="$charity->status->color()">{{ $charity->status->label() }}</x-badge>
                                @if ($charity->isDemo())
                                    <x-badge color="primary">{{ __('Demo') }}</x-badge>
                                @endif</td>
                            <td class="{{ $td }} text-foreground">
                                {{ $plan?->name() ?? __('No plan') }}
                                @if ($plan !== null && ! $charity->subscription()?->valid())
                                    <span class="text-muted-foreground">· {{ __('Trial') }}</span>
                                @endif
                            </td>
                            <td class="{{ $td }} text-foreground">{{ \Illuminate\Support\Number::format($charity->users_count, locale: app()->getLocale()) }}</td>
                            <td class="{{ $td }} whitespace-nowrap text-muted-foreground sm:pe-6">{{ $charity->created_at?->translatedFormat('j M Y') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($charities->hasPages())
            <div class="border-t border-border px-4 py-3 sm:px-6">{{ $charities->links() }}</div>
        @endif
    @endif
</section>
</div>
