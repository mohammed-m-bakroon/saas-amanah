@props(['title', 'description' => null, 'breadcrumbs' => []])

{{--
    Page heading with optional breadcrumbs (Filament-style). $breadcrumbs: [url => label, ..., 'Current page'];
    entries with a numeric key are plain text (the current page).
--}}
<div class="flex flex-wrap items-end justify-between gap-4">
    <div class="min-w-0">
        @if ($breadcrumbs !== [])
            <nav aria-label="{{ __('Breadcrumb') }}" class="mb-2">
                <ol class="flex flex-wrap items-center gap-1 text-sm text-muted-foreground">
                    @foreach ($breadcrumbs as $url => $crumb)
                        <li class="flex items-center gap-1">
                            @if (! $loop->first)
                                <x-icon name="chevron-down" class="size-4 -rotate-90 rtl:rotate-90" />
                            @endif
                            @if (is_string($url))
                                <a href="{{ $url }}" class="inline-flex min-h-11 items-center font-medium hover:text-foreground hover:underline">{{ $crumb }}</a>
                            @else
                                <span aria-current="page">{{ $crumb }}</span>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </nav>
        @endif
        <h1 class="text-xl font-bold tracking-tight text-foreground sm:text-2xl">{{ $title }}</h1>
        @if ($description)
            <p class="mt-1 text-sm text-muted-foreground">{{ $description }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex flex-wrap items-center gap-3">{{ $actions }}</div>
    @endisset
</div>
