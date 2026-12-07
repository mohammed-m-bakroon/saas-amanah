@props(['label', 'value', 'icon', 'note' => null])

{{--
    Overview number card, soft look: the label, the big number, an optional note and an optional mini chart
    (<x-sparkline>) in the slot, with a tinted icon in the top corner. Rendered inside a <dl>, so the card
    holds only dt/dd: the icon is the last (decorative) dd, placed in the corner.
--}}
<div {{ $attributes->class('relative flex flex-col rounded-2xl border border-border/60 bg-card p-5 shadow-soft') }}>
    <dt class="min-h-10 pe-12 text-sm font-medium text-muted-foreground">{{ $label }}</dt>
    <dd class="-mt-3 truncate text-2xl font-bold tracking-tight text-foreground">{{ $value }}</dd>
    @if ($note)
        <dd class="mt-1 text-xs text-muted-foreground">{{ $note }}</dd>
    @endif
    @if ($slot->isNotEmpty())
        <dd class="mt-4">{{ $slot }}</dd>
    @endif
    <dd class="absolute end-5 top-5 flex size-10 items-center justify-center rounded-full bg-primary/10 text-primary-hover" aria-hidden="true">
        <x-icon :name="$icon" class="size-5" />
    </dd>
</div>
