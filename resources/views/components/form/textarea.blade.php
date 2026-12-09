@props(['id', 'label' => null, 'hint' => null, 'required' => false, 'rows' => 3, 'errorKey' => null])

@php
    $errorKey ??= $attributes->wire('model')->value();
    $error = $errorKey ? $errors->first($errorKey) : null;
    $describedBy = $error ? "$id-error" : ($hint ? "$id-hint" : null);
@endphp
<x-form.field :id="$id" :label="$label" :required="$required" :hint="$hint" :error="$error">
    <textarea id="{{ $id }}" rows="{{ $rows }}"
        @if ($required) required @endif
        @if ($error) aria-invalid="true" @endif
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->class([
            'block w-full rounded-xl border-0 bg-card px-3 py-2 text-base text-foreground shadow-sm ring-1 transition duration-75 placeholder:text-muted-foreground/70 focus:ring-2 focus-visible:outline-none',
            'ring-destructive focus:ring-destructive' => $error,
            'ring-foreground/15 focus:ring-primary-ink' => ! $error,
        ]) }}></textarea>
</x-form.field>
