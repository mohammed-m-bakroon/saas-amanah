@props(['name', 'label', 'multiline' => false, 'rows' => 3, 'max' => null, 'hint' => null, 'required' => false])

{{--
    One text in every supported language (Livewire: binds "{name}.{locale}").
    Each input is written in its own direction, so Arabic and English both read naturally.
--}}
@php
    use App\Support\Locale;
@endphp
<fieldset {{ $attributes->class('space-y-3') }}>
    <legend class="text-sm font-medium leading-6 text-foreground">
        {{ $label }}@if ($required)<span class="ms-0.5 text-destructive" aria-hidden="true">*</span>@endif
    </legend>
    @if ($hint)
        <p class="!mt-0 text-sm text-muted-foreground">{{ $hint }}</p>
    @endif
    <div class="grid gap-4 md:grid-cols-2">
        @foreach (Locale::supported() as $locale => $nativeName)
            <div lang="{{ $locale }}" dir="{{ Locale::direction($locale) }}">
                @if ($multiline)
                    <x-form.textarea :id="$name.'-'.$locale" :label="$nativeName" :rows="$rows"
                        wire:model="{{ $name }}.{{ $locale }}" :maxlength="$max" />
                @else
                    <x-form.input :id="$name.'-'.$locale" :label="$nativeName"
                        wire:model="{{ $name }}.{{ $locale }}" :maxlength="$max" />
                @endif
            </div>
        @endforeach
    </div>
</fieldset>
