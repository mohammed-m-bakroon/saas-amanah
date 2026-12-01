{{-- Form footer (dashboard v3): a floating card under the last section, sticky so Save is always in reach. --}}
<div {{ $attributes->class('sticky bottom-4 z-10 flex flex-wrap items-center gap-3 rounded-2xl bg-card/95 px-4 py-3 shadow-lg ring-1 ring-foreground/5 backdrop-blur') }}>
    {{ $slot }}
</div>
