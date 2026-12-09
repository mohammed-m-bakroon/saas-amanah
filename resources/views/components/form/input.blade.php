@props([
    'id', 'label' => null, 'hint' => null, 'required' => false, 'srLabel' => false,
    'type' => 'text', 'prefix' => null, 'suffix' => null, 'prefixIcon' => null,
    'errorKey' => null, 'wrapperClass' => null,
])

{{--
    Text input (Filament-style): a soft ring around the control, a 2px brand ring while focused,
    optional prefix/suffix add-ons ("https://", currency) or a prefix icon. Livewire: pass wire:model;
    its value is also the validation key unless `error-key` says otherwise.
--}}
@php
    $errorKey ??= $attributes->wire('model')->value();
    $error = $errorKey ? $errors->first($errorKey) : null;
    $describedBy = $error ? "$id-error" : ($hint ? "$id-hint" : null);
    $addon = 'flex shrink-0 items-center px-3 text-sm text-muted-foreground';
@endphp
<x-form.field :id="$id" :label="$label" :required="$required" :hint="$hint" :error="$error" :sr-label="$srLabel" :class="$wrapperClass">
    <div @class([
        'flex min-h-11 overflow-hidden rounded-xl bg-card shadow-sm ring-1 transition duration-75 focus-within:ring-2',
        'ring-destructive focus-within:ring-destructive' => $error,
        'ring-foreground/15 focus-within:ring-primary-ink' => ! $error,
    ])>
        @if ($prefixIcon)
            <span class="flex shrink-0 items-center ps-3 text-muted-foreground"><x-icon :name="$prefixIcon" class="size-5" /></span>
        @elseif ($prefix)
            <span class="{{ $addon }} border-e border-border bg-muted/60">{{ $prefix }}</span>
        @endif

        <input id="{{ $id }}" type="{{ $type }}"
            @if ($required) required @endif
            @if ($error) aria-invalid="true" @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->class('block w-full min-w-0 flex-1 border-0 bg-transparent px-3 py-2 text-base text-foreground placeholder:text-muted-foreground/70 focus-visible:outline-none') }}>

        @if ($suffix)
            <span class="{{ $addon }} border-s border-border bg-muted/60 font-medium">{{ $suffix }}</span>
        @endif
    </div>
</x-form.field>
