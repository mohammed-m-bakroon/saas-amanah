@props(['name', 'label', 'multiline' => false, 'rows' => 3, 'max' => null, 'hint' => null])

{{--
    One text in every supported language (Livewire: binds "{name}.{locale}").
    Each input is written in its own direction, so Arabic and English both read naturally.
--}}
@php
    use App\Support\Locale;

    $control = 'mt-1 block min-h-11 w-full rounded-md border bg-card px-3 py-2 text-base text-foreground';
@endphp
<fieldset {{ $attributes->class('space-y-3') }}>
    <legend class="text-sm font-medium text-foreground">{{ $label }}</legend>
    @if ($hint)
        <p class="!mt-0 text-sm text-muted-foreground">{{ $hint }}</p>
    @endif
    <div class="grid gap-3 md:grid-cols-2">
        @foreach (Locale::supported() as $locale => $nativeName)
            @php
                $id = "$name-$locale";
                $error = $errors->first("$name.$locale");
            @endphp
            <div lang="{{ $locale }}" dir="{{ Locale::direction($locale) }}">
                <label for="{{ $id }}" class="block text-sm text-muted-foreground">{{ $nativeName }}</label>
                @if ($multiline)
                    <textarea id="{{ $id }}" wire:model="{{ $name }}.{{ $locale }}" rows="{{ $rows }}" @if ($max) maxlength="{{ $max }}" @endif
                        @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
                        @class([$control, 'border-destructive' => $error, 'border-input' => ! $error])></textarea>
                @else
                    <input id="{{ $id }}" type="text" wire:model="{{ $name }}.{{ $locale }}" @if ($max) maxlength="{{ $max }}" @endif
                        @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
                        @class([$control, 'border-destructive' => $error, 'border-input' => ! $error])>
                @endif
                @if ($error)
                    <p id="{{ $id }}-error" class="mt-1 text-sm text-destructive">{{ $error }}</p>
                @endif
            </div>
        @endforeach
    </div>
</fieldset>
