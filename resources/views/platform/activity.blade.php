@php
    $pageLink = 'inline-flex min-h-11 items-center rounded-lg border border-border bg-card px-4 text-sm font-medium text-foreground transition-colors duration-150 hover:bg-muted';
@endphp
<x-layouts.admin :title="__('Admin activity')">
    <x-page-header :title="__('Admin activity')" :description="__('What platform admins did, newest first: suspensions, reactivations, dashboards opened and trials extended.')" />

    <x-card :padded="false">
        @if ($actions->isEmpty())
            <div class="flex flex-col items-center px-6 py-16 text-center">
                <span class="flex size-12 items-center justify-center rounded-full bg-primary/10 text-primary-hover"><x-icon name="shield" class="size-6" /></span>
                <h2 class="mt-3 font-semibold text-foreground">{{ __('Nothing here yet') }}</h2>
                <p class="mt-1 text-sm text-muted-foreground">{{ __('Actions taken in this panel will appear here.') }}</p>
            </div>
        @else
            <x-admin-activity-list :actions="$actions" />

            @if ($actions->hasPages())
                <nav class="flex items-center justify-between gap-3 border-t border-border px-4 py-3 sm:px-6" aria-label="{{ __('Pages') }}">
                    @if ($actions->previousPageUrl())
                        <a href="{{ $actions->previousPageUrl() }}" class="{{ $pageLink }}">{{ __('Previous') }}</a>
                    @else
                        <span></span>
                    @endif
                    @if ($actions->nextPageUrl())
                        <a href="{{ $actions->nextPageUrl() }}" class="{{ $pageLink }}">{{ __('Next') }}</a>
                    @endif
                </nav>
            @endif
        @endif
    </x-card>
</x-layouts.admin>
