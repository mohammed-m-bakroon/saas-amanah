@props(['color' => 'gray', 'icon' => null])

{{--
    Status pill (dashboard v3): outlined, rounded, with a dot in the same color, or an icon instead of the dot.
    Colors: primary, success, warning, danger, gray. The text says the status; color is only a hint.
--}}
<span {{ $attributes->class([
    'inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-0.5 text-xs font-medium',
    'border-primary/30 bg-primary/5 text-primary-hover' => $color === 'primary',
    'border-success/30 bg-success-bg text-success' => $color === 'success',
    'border-warning/30 bg-warning-bg text-warning' => $color === 'warning',
    'border-destructive/30 bg-destructive/5 text-destructive' => $color === 'danger',
    'border-border bg-card text-muted-foreground' => $color === 'gray',
]) }}>
    @if ($icon)
        <x-icon :name="$icon" class="size-3.5" />
    @else
        <span class="size-1.5 shrink-0 rounded-full bg-current" aria-hidden="true"></span>
    @endif
    {{ $slot }}
</span>
