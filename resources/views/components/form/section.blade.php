@props(['heading', 'description' => null, 'aside' => true])

{{--
    Form section (Filament-style): a heading + description and a card holding the fields.
    `aside`: on wide screens the heading sits beside the card instead of above it.
--}}
@php($headingId = 'section-'.\Illuminate\Support\Str::slug($heading).'-'.substr(md5($heading), 0, 6))
<section aria-labelledby="{{ $headingId }}" @class([
    'grid gap-x-8 gap-y-4',
    'lg:grid-cols-3' => $aside,
])>
    <div @class(['lg:pt-2' => $aside])>
        <h2 id="{{ $headingId }}" class="text-base font-semibold leading-6 text-foreground">{{ $heading }}</h2>
        @if ($description)
            <p class="mt-1 text-sm text-muted-foreground">{{ $description }}</p>
        @endif
    </div>

    <div {{ $attributes->class([
        'space-y-6 rounded-3xl border border-border/60 bg-card p-6 shadow-soft',
        'lg:col-span-2' => $aside,
    ]) }}>
        {{ $slot }}
    </div>
</section>
