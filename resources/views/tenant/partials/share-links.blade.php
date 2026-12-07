{{--
    Share a page: WhatsApp, X, Facebook (plain share links, no scripts or trackers from those sites) and
    "Copy link" with a spoken confirmation. Expects $url and $text.
--}}
@php
    $links = [
        'WhatsApp' => 'https://wa.me/?text='.rawurlencode($text.' '.$url),
        'X' => 'https://x.com/intent/post?text='.rawurlencode($text).'&url='.rawurlencode($url),
        'Facebook' => 'https://www.facebook.com/sharer/sharer.php?u='.rawurlencode($url),
    ];
    $pill = 'inline-flex min-h-11 items-center gap-2 rounded-full border border-border bg-card px-4 text-sm font-semibold text-foreground transition-colors duration-150 hover:border-[var(--brand-primary)] hover:bg-muted';
@endphp
<div x-data="{ copied: false }" class="flex flex-wrap items-center gap-2">
    <span class="me-1 flex items-center gap-2 text-sm font-medium text-muted-foreground">
        <x-icon name="share" class="size-4" />{{ __('Share') }}
    </span>
    @foreach ($links as $network => $href)
        <a href="{{ $href }}" target="_blank" rel="noopener noreferrer" class="{{ $pill }}">
            {{ $network }}<span class="sr-only"> ({{ __('opens in a new tab') }})</span>
        </a>
    @endforeach
    <button type="button" class="{{ $pill }}"
        x-on:click="navigator.clipboard.writeText(@js($url)).then(() => { copied = true; setTimeout(() => copied = false, 2500) })">
        <x-icon name="link" class="size-4" />
        <span x-show="! copied">{{ __('Copy link') }}</span>
        <span x-show="copied" x-cloak class="text-success">{{ __('Link copied') }}</span>
    </button>
    <span class="sr-only" role="status" x-text="copied ? @js(__('Link copied')) : ''"></span>
</div>
