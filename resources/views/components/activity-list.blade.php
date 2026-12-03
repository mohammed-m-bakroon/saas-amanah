@props(['activities'])

{{-- FR-23: entries of the activity log (Activity page and the overview's "Recent activity"). --}}
<ul {{ $attributes->class('divide-y divide-border') }}>
    @foreach ($activities as $activity)
        <li class="flex gap-3 px-5 py-3">
            <span class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary-hover">
                <x-icon :name="$activity->action->icon()" class="size-4" />
            </span>
            <div class="min-w-0">
                <p class="text-sm text-foreground">{{ $activity->sentence() }}</p>
                <p class="mt-0.5 text-xs text-muted-foreground">
                    <time datetime="{{ $activity->created_at->toIso8601String() }}" title="{{ $activity->created_at->translatedFormat('j F Y, H:i') }}">{{ $activity->created_at->diffForHumans() }}</time>
                </p>
            </div>
        </li>
    @endforeach
</ul>
