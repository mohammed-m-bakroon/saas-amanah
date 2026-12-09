@props(['id', 'label' => null, 'hint' => null, 'required' => false, 'srLabel' => false, 'errorKey' => null])

@php
    $errorKey ??= $attributes->wire('model')->value();
    $error = $errorKey ? $errors->first($errorKey) : null;
    $describedBy = $error ? "$id-error" : ($hint ? "$id-hint" : null);
@endphp
<x-form.field :id="$id" :label="$label" :required="$required" :hint="$hint" :error="$error" :sr-label="$srLabel">
    <div class="relative">
        <select id="{{ $id }}"
            @if ($error) aria-invalid="true" @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->class([
                'block min-h-11 w-full appearance-none rounded-xl border-0 bg-card py-2 pe-10 ps-3 text-base text-foreground shadow-sm ring-1 transition duration-75 focus:ring-2 focus-visible:outline-none',
                'ring-destructive focus:ring-destructive' => $error,
                'ring-foreground/15 focus:ring-primary-ink' => ! $error,
            ]) }}>
            {{ $slot }}
        </select>
        <x-icon name="chevron-down" class="pointer-events-none absolute end-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
    </div>
</x-form.field>
