@props(['name', 'label', 'type' => 'text', 'hint' => null])

{{--
    Works in Livewire forms (pass wire:model) and in plain HTML forms: `name` is
    printed on the input because a browser only submits fields that have one.
    Focus style comes from the global :focus-visible rule in app.css.
--}}
<div>
    <label for="{{ $name }}" class="block text-sm font-medium text-foreground">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}"
        @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @elseif ($hint) aria-describedby="{{ $name }}-hint" @enderror
        {{ $attributes->class([
            'mt-1 block min-h-11 w-full rounded-md border bg-card px-3 py-2 text-base text-foreground',
            'border-destructive' => $errors->has($name),
            'border-input' => ! $errors->has($name),
        ]) }}>
    @error($name)
        <p id="{{ $name }}-error" class="mt-1 text-sm text-destructive">{{ $message }}</p>
    @else
        @if ($hint)
            <p id="{{ $name }}-hint" class="mt-1 text-sm text-muted-foreground">{{ $hint }}</p>
        @endif
    @enderror
</div>
