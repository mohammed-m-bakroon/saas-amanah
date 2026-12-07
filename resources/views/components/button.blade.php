@props(['variant' => 'primary', 'type' => 'submit', 'loading' => false])

{{--
    Amanah button (design-system/amanah/MASTER.md). Variants: primary, accent (main conversion CTA only),
    secondary. `loading` (Livewire forms only) disables the button and shows a spinner while a request runs.
--}}
<button type="{{ $type }}"
    @if ($loading) wire:loading.attr="disabled" @endif
    {{ $attributes->class([
        'inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-4 py-2 text-sm font-semibold transition-colors duration-150 disabled:cursor-not-allowed disabled:opacity-60',
        'bg-primary text-on-primary shadow-sm hover:bg-primary-hover' => $variant === 'primary',
        'bg-accent text-on-accent shadow-sm hover:bg-accent-hover' => $variant === 'accent',
        'border border-border bg-card text-foreground hover:bg-muted' => $variant === 'secondary',
    ]) }}>
    @if ($loading)
        <svg wire:loading class="size-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" class="opacity-25" />
            <path d="M4 12a8 8 0 0 1 8-8" stroke="currentColor" stroke-width="4" stroke-linecap="round" />
        </svg>
    @endif
    {{ $slot }}
</button>
