@props(['heading' => null, 'description' => null, 'padded' => true, 'headingLevel' => 'h2'])

{{--
    Dashboard card, soft look: rounded, a faint edge and a wide soft shadow. Optional header (heading,
    description and an `actions` slot on the end) above a faint line. `padded` = padding around the body;
    turn it off for tables and lists that run edge to edge.
--}}
@php($headingId = $heading ? 'card-'.\Illuminate\Support\Str::slug($heading).'-'.substr(md5($heading), 0, 6) : null)
<section @if ($headingId) aria-labelledby="{{ $headingId }}" @endif
    {{ $attributes->class('overflow-hidden rounded-2xl border border-border/60 bg-card shadow-soft') }}>
    @if ($heading)
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border/60 px-5 py-4">
            <div class="min-w-0">
                <{{ $headingLevel }} id="{{ $headingId }}" class="font-semibold text-foreground">{{ $heading }}</{{ $headingLevel }}>
                @if ($description)
                    <p class="mt-0.5 text-sm text-muted-foreground">{{ $description }}</p>
                @endif
            </div>
            @isset($actions)
                <div class="flex shrink-0 flex-wrap items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @endif

    <div @class(['p-5' => $padded])>
        {{ $slot }}
    </div>
</section>
