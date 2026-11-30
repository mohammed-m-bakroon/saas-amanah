{{-- Form footer: buttons start-aligned under the last section (Filament-style), sticky so Save is always in reach. --}}
<div {{ $attributes->class('sticky bottom-0 z-10 -mx-4 flex flex-wrap items-center gap-3 border-t border-border bg-muted/95 px-4 py-3 backdrop-blur lg:-mx-8 lg:px-8') }}>
    {{ $slot }}
</div>
