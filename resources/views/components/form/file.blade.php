@props(['id', 'label', 'hint' => null, 'preview' => null, 'previewAlt' => '', 'aspect' => 'aspect-video', 'accept' => 'image/png,image/jpeg,image/webp'])

{{--
    Image upload (Filament-style drop area). The real file input fills the dashed box, so clicking
    anywhere or dropping a file works, and it stays a normal focusable input for the keyboard.
    The remove/replace actions go in the slot.
--}}
@php
    $errorKey = $attributes->wire('model')->value();
    $error = $errors->first($errorKey);
    $describedBy = $error ? "$id-error" : ($hint ? "$id-hint" : null);
@endphp
<x-form.field :id="$id" :label="$label" :hint="$hint" :error="$error">
    @if ($preview)
        <img src="{{ $preview }}" alt="{{ $previewAlt }}" class="mb-3 {{ $aspect }} w-full rounded-xl object-cover ring-1 ring-foreground/10">
    @endif

    <div @class([
        'relative flex min-h-28 flex-col items-center justify-center gap-1 rounded-xl border-2 border-dashed bg-muted/40 px-4 py-5 text-center transition-colors duration-75 focus-within:border-primary-ink hover:bg-muted',
        'border-destructive' => $error,
        'border-foreground/15' => ! $error,
    ])>
        <svg class="size-8 text-muted-foreground" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5" />
        </svg>
        <p class="text-sm text-foreground"><span class="font-semibold text-primary-ink">{{ __('Choose a file') }}</span> {{ __('or drag it here') }}</p>
        <p wire:loading wire:target="{{ $errorKey }}" class="text-sm text-muted-foreground" role="status">{{ __('Uploading…') }}</p>
        <input id="{{ $id }}" type="file" accept="{{ $accept }}"
            @if ($error) aria-invalid="true" @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->class('absolute inset-0 size-full cursor-pointer opacity-0') }}>
    </div>

    {{ $slot }}
</x-form.field>
