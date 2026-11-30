@props(['color' => 'gray', 'icon' => null])

{{-- Small status label (Filament-style). Colors: primary, success, warning, danger, gray. --}}
<span {{ $attributes->class([
    'inline-flex items-center gap-1 whitespace-nowrap rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset',
    'bg-primary/10 text-primary-hover ring-primary/20' => $color === 'primary',
    'bg-success-bg text-success ring-success/20' => $color === 'success',
    'bg-warning-bg text-warning ring-warning/25' => $color === 'warning',
    'bg-destructive/10 text-destructive ring-destructive/20' => $color === 'danger',
    'bg-muted text-muted-foreground ring-foreground/10' => $color === 'gray',
]) }}>
    @if ($icon)<x-icon :name="$icon" class="size-3.5" />@endif
    {{ $slot }}
</span>
