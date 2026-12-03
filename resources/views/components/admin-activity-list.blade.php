@props(['actions'])
{{-- FR-24: admin activity entries (App\Domain\Platform\Models\AdminAction), newest first. --}}
<ul class="divide-y divide-border">
    @foreach ($actions as $action)
        <li class="flex gap-3 px-5 py-4">
            <span class="flex size-9 shrink-0 items-center justify-center rounded-full {{ $action->action->tone() }}">
                <x-icon :name="$action->action->icon()" class="size-4" />
            </span>
            <div class="min-w-0 flex-1">
                <p class="text-sm text-foreground">{{ $action->sentence() }}</p>
                @if ($action->details())
                    <p class="mt-1 rounded-lg bg-muted/60 px-3 py-2 text-sm text-muted-foreground">{{ $action->details() }}</p>
                @endif
                <p class="mt-0.5 text-xs text-muted-foreground">
                    <time datetime="{{ $action->created_at->toIso8601String() }}" title="{{ $action->created_at->translatedFormat('j F Y, H:i') }}">{{ $action->created_at->diffForHumans() }}</time>
                </p>
            </div>
        </li>
    @endforeach
</ul>
