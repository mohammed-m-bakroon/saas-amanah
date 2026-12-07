@php
    $pageLink = 'inline-flex min-h-11 items-center rounded-xl border border-border bg-card px-4 text-sm font-medium text-foreground transition-colors duration-150 hover:bg-muted';
@endphp
<x-layouts.dashboard :title="__('Activity')">
    <x-page-header :title="__('Activity')" :description="__('Who changed what in your charity, newest first.')" />

    <x-card :padded="false">
        @if ($activities->isEmpty())
            <div class="flex flex-col items-center px-6 py-16 text-center">
                <span class="flex size-12 items-center justify-center rounded-full bg-primary/10 text-primary-hover"><x-icon name="clock" class="size-6" /></span>
                <h2 class="mt-3 font-semibold text-foreground">{{ __('Nothing here yet') }}</h2>
                <p class="mt-1 text-sm text-muted-foreground">{{ __('Changes to campaigns, the team and your site will appear here.') }}</p>
            </div>
        @else
            <x-activity-list :activities="$activities" />

            @if ($activities->hasPages())
                <nav class="flex items-center justify-between gap-3 border-t border-border px-4 py-3 sm:px-6" aria-label="{{ __('Pages') }}">
                    @if ($activities->previousPageUrl())
                        <a href="{{ $activities->previousPageUrl() }}" class="{{ $pageLink }}">{{ __('Previous') }}</a>
                    @else
                        <span></span>
                    @endif
                    @if ($activities->nextPageUrl())
                        <a href="{{ $activities->nextPageUrl() }}" class="{{ $pageLink }}">{{ __('Next') }}</a>
                    @endif
                </nav>
            @endif
        @endif
    </x-card>
</x-layouts.dashboard>
