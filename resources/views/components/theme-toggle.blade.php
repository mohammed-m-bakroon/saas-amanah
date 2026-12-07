{{-- Dashboards: light/dark switch in the top bar (resources/js/theme.js). Moon in light mode, sun in dark mode. --}}
<button type="button" data-theme-toggle aria-pressed="false" aria-label="{{ __('Dark mode') }}" title="{{ __('Dark mode') }}"
    {{ $attributes->class('inline-flex size-10 shrink-0 items-center justify-center rounded-full text-muted-foreground transition-colors duration-150 hover:bg-muted hover:text-foreground') }}>
    <x-icon name="moon" class="size-5 dark:hidden" />
    <x-icon name="sun" class="hidden size-5 dark:block" />
</button>
