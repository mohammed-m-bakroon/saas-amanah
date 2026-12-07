@php
    $preview = ! $errors->has('image') && $image?->isPreviewable() ? $image->temporaryUrl() : null;
    $campaignTitle = $this->campaign->title;
@endphp

<div class="max-w-5xl">
    <x-page-header :title="__('Campaign updates')" :description="__('Tell donors what their gifts made possible. Updates show on the campaign page, newest first.')"
        :breadcrumbs="[route('tenant.campaigns') => __('Campaigns'), $campaignTitle, __('Updates')]">
        <x-slot:actions>
            <a href="{{ route('tenant.donate', $this->campaign) }}" target="_blank" rel="noopener"
                class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-border bg-card px-4 text-sm font-semibold text-foreground transition-colors duration-150 hover:bg-muted">
                <x-icon name="external" class="size-4" />{{ __('View campaign page') }}<span class="sr-only"> ({{ __('opens in a new tab') }})</span>
            </a>
        </x-slot:actions>
    </x-page-header>

    @if ($status)
        <p class="mt-6 flex items-center gap-2 rounded-2xl bg-success-bg p-3 text-sm font-medium text-success ring-1 ring-success/20" role="status">
            <x-icon name="check-circle" class="size-5" />{{ $status }}
        </p>
    @endif

    <form wire:submit="post" class="mt-8 space-y-8">
        <x-form.section :heading="__('New update')" :description="__('Write it in one language or both. Visitors reading the other language see the one you wrote.')">
            <x-translated-field name="title" :label="__('Title')" :max="120" :hint="__('For example: We delivered 200 food baskets')" />
            <x-translated-field name="body" :label="__('Text')" multiline :rows="4" :max="3000" />
            <x-form.file id="image" :label="__('Photo')" wire:model="image" aspect="aspect-video"
                :hint="__('Optional. PNG, JPG or WebP, up to 5 MB.')" :preview="$preview" :preview-alt="__('Photo preview')" />
        </x-form.section>

        <x-form.actions>
            <x-button loading wire:target="post,image"><x-icon name="paper-airplane" class="size-4 rtl:-scale-x-100" />{{ __('Post update') }}</x-button>
        </x-form.actions>
    </form>

    <x-card class="mt-8" :heading="__('Posted updates')" :padded="false">
        @if ($this->updates->isEmpty())
            <p class="px-5 py-8 text-center text-muted-foreground">{{ __('No updates yet. Your first one will show on the campaign page.') }}</p>
        @else
            <ul class="divide-y divide-border/60">
                @foreach ($this->updates as $update)
                    <li wire:key="update-{{ $update->id }}" class="flex items-start gap-4 px-5 py-4">
                        @if ($update->imageUrl())
                            <img src="{{ $update->imageUrl() }}" alt="" width="96" height="96" class="size-16 shrink-0 rounded-xl bg-muted object-cover">
                        @else
                            <span class="flex size-16 shrink-0 items-center justify-center rounded-xl bg-muted text-muted-foreground" aria-hidden="true"><x-icon name="newspaper" class="size-6" /></span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-foreground">{{ $update->text('title') }}</p>
                            <p class="mt-0.5 line-clamp-2 text-sm text-muted-foreground">{{ $update->text('body') }}</p>
                            <p class="mt-1 text-xs text-muted-foreground">
                                {{ $update->created_at->translatedFormat('j F Y') }}@if ($update->user), {{ $update->user->name }}@endif
                            </p>
                        </div>
                        <button type="button" wire:click="delete({{ $update->id }})" wire:confirm="{{ __('Delete this update? It will disappear from the campaign page.') }}"
                            class="inline-flex size-10 shrink-0 items-center justify-center rounded-xl text-destructive transition-colors duration-150 hover:bg-destructive/10"
                            aria-label="{{ __('Delete update') }}" title="{{ __('Delete update') }}"><x-icon name="trash" class="size-4" /></button>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>
</div>
