@props(['id', 'label' => null, 'required' => false, 'hint' => null, 'error' => null, 'srLabel' => false])

{{--
    Label above, control in the slot, then the error (or the hint). The control must point to
    "{id}-error" / "{id}-hint" with aria-describedby: the input components here do that.
--}}
<div {{ $attributes }}>
    @if ($label)
        <label for="{{ $id }}" @class(['mb-2 block text-sm font-medium leading-6 text-foreground', 'sr-only' => $srLabel])>
            {{ $label }}@if ($required)<span class="ms-0.5 text-destructive" aria-hidden="true">*</span>@endif
        </label>
    @endif

    {{ $slot }}

    @if ($error)
        <p id="{{ $id }}-error" class="mt-2 text-sm text-destructive">{{ $error }}</p>
    @elseif ($hint)
        <p id="{{ $id }}-hint" class="mt-2 text-sm text-muted-foreground">{{ $hint }}</p>
    @endif
</div>
