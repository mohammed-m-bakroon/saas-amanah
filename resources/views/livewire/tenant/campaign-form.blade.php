@php
    $existingImage = $this->campaign?->imageUrl();
    $preview = ! $errors->has('image') && $image?->isPreviewable() ? $image->temporaryUrl() : $existingImage;
    $pageTitle = $campaignId === null ? __('New campaign') : __('Edit campaign');
@endphp

<div class="max-w-5xl">
    <x-page-header :title="$pageTitle" :breadcrumbs="[route('tenant.campaigns') => __('Campaigns'), $pageTitle]" />

    <form wire:submit="save" class="mt-8 space-y-8">
        <x-form.section :heading="__('Campaign details')" :description="__('Donors read this on your public site. Fill in the title and description in every language.')">
            <x-translated-field name="title" :label="__('Title')" :max="150" required />
            <x-translated-field name="description" :label="__('Description')" multiline :rows="6" :max="5000" required />
        </x-form.section>

        <x-form.section :heading="__('Goal and dates')" :description="__('How much you want to raise and until when.')">
            <div class="grid gap-6 sm:grid-cols-2">
                <x-form.input id="goal" :label="__('Goal')" required wire:model="goal" :suffix="$currency"
                    inputmode="decimal" dir="ltr" autocomplete="off" placeholder="10000"
                    :hint="__('The amount you want to raise.')" />

                <x-form.input id="ends_at" type="date" :label="__('End date')" wire:model="ends_at"
                    :min="now()->addDay()->format('Y-m-d')"
                    :hint="__('Optional. Leave empty for an ongoing campaign.')" />
            </div>
        </x-form.section>

        <x-form.section :heading="__('Image')" :description="__('Optional. PNG, JPG or WebP, up to 4 MB. A wide photo (16:9) looks best.')">
            <x-form.file id="image" :label="__('Campaign image')" wire:model="image"
                :preview="$preview" :preview-alt="__('Campaign image preview')">
                @if ($existingImage && ! $image)
                    <button type="button" wire:click="removeImage" wire:confirm="{{ __('Remove the image?') }}"
                        class="mt-2 inline-flex min-h-11 items-center gap-1 text-sm font-medium text-destructive hover:underline">
                        <x-icon name="trash" class="size-4" />
                        {{ __('Remove image') }}
                    </button>
                @endif
            </x-form.file>
        </x-form.section>

        <x-form.actions>
            <x-button loading wire:target="save,image">
                {{ $campaignId === null ? __('Save as draft') : __('Save changes') }}
            </x-button>
            <a href="{{ route('tenant.campaigns') }}" class="inline-flex min-h-11 items-center rounded-md bg-card px-4 py-2 font-semibold text-foreground shadow-sm ring-1 ring-foreground/15 transition-colors duration-150 hover:bg-muted">{{ __('Cancel') }}</a>
        </x-form.actions>
    </form>
</div>
