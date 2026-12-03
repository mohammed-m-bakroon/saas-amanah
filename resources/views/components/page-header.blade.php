@props(['title', 'description' => null, 'breadcrumbs' => []])

{{--
    Dashboard v4: the one heading every dashboard page starts with (title, description, optional
    breadcrumbs, `actions` slot on the end). $breadcrumbs: [url => label, ..., 'Current page'];
    entries with a numeric key are plain text (the current page).
--}}
<div {{ $attributes->class('mb-6 flex flex-wrap items-end justify-between gap-4') }}>
    <div class="min-w-0">
        @if ($breadcrumbs !== [])
            <nav aria-label="{{ __('Breadcrumb') }}" class="mb-1">
                <ol class="flex flex-wrap items-center gap-1 text-sm text-muted-foreground">
                    @foreach ($breadcrumbs as $url => $crumb)
                        <li class="flex items-center gap-1">
                            @if (! $loop->first)
                                <x-icon name="chevron-down" class="size-4 -rotate-90 rtl:rotate-90" />
                            @endif
                            @if (is_string($url))
                                <a href="{{ $url }}" class="inline-flex min-h-11 items-center font-medium transition-colors duration-150 hover:text-foreground hover:underline">{{ $crumb }}</a>
                            @else
                                <span aria-current="page">{{ $crumb }}</span>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </nav>
        @endif
        <h1 class="text-2xl font-semibold tracking-tight text-foreground">{{ $title }}</h1>
        @if ($description)
            <p class="mt-1 max-w-2xl text-sm text-muted-foreground">{{ $description }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</div>
