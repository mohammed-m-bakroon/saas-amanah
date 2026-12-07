@props(['color' => 'gray', 'icon' => null])

{{--
    Status pill, soft look: a lightly tinted fill (no outline), with a dot in the same color, or an icon instead
    of the dot. Colors: primary, success, warning, danger, gray. The text says the status; color is only a hint.
--}}
<span {{ $attributes->class([
    'inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold',
    'bg-primary/10 text-primary-hover' => $color === 'primary',
    'bg-success-bg text-success' => $color === 'success',
    'bg-warning-bg text-warning' => $color === 'warning',
    'bg-destructive/10 text-destructive' => $color === 'danger',
    'bg-muted text-muted-foreground' => $color === 'gray',
]) }}>
    @if ($icon)
        <x-icon :name="$icon" class="size-3.5" />
    @else
        <span class="size-1.5 shrink-0 rounded-full bg-current" aria-hidden="true"></span>
    @endif
    {{ $slot }}
</span>
