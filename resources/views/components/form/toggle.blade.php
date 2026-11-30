@props(['id', 'label'])

{{-- On/off switch (Filament-style). A real checkbox with role="switch", so keyboards and screen readers get it for free. --}}
<label for="{{ $id }}" class="inline-flex min-h-11 cursor-pointer items-center gap-3">
    <input id="{{ $id }}" type="checkbox" role="switch" {{ $attributes->class('peer sr-only') }}>
    <span aria-hidden="true" class="relative inline-flex h-6 w-11 shrink-0 rounded-full bg-foreground/20 transition-colors duration-150
        peer-checked:bg-primary peer-focus-visible:outline peer-focus-visible:outline-3 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-ring
        after:absolute after:start-0.5 after:top-0.5 after:size-5 after:rounded-full after:bg-white after:shadow after:transition-transform after:duration-150
        peer-checked:after:translate-x-5 rtl:peer-checked:after:-translate-x-5"></span>
    <span class="font-medium text-foreground">{{ $label }}</span>
</label>
