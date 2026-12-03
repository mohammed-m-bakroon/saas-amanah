{{-- Form footer (dashboard v4): a bar under the last section, sticky so Save is always in reach. --}}
<div {{ $attributes->class('sticky bottom-4 z-10 flex flex-wrap items-center justify-end gap-3 rounded-xl border border-border bg-card/95 px-4 py-3 shadow-lg backdrop-blur') }}>
    {{ $slot }}
</div>
