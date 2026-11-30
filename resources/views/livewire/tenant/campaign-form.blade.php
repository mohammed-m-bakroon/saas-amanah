@php
    use App\Support\Locale;

    $control = 'mt-1 block min-h-11 w-full rounded-md border bg-card px-3 py-2 text-base text-foreground';
    $existingImage = $this->campaign?->imageUrl();
@endphp

<div class="mx-auto max-w-2xl">
    <a href="{{ route('tenant.campaigns') }}" class="inline-flex min-h-11 items-center text-sm font-medium text-primary underline underline-offset-2 hover:text-primary-hover">{{ __('Campaigns') }}</a>
    <h1 class="text-2xl font-bold text-foreground">{{ $campaignId === null ? __('New campaign') : __('Edit campaign') }}</h1>
    <p class="mt-1 text-muted-foreground">{{ __('Fill in the title and description in every language.') }}</p>

    <form wire:submit="save" class="mt-6 space-y-6">
        {{-- One block per language, each in its own direction so Arabic and English both read naturally. --}}
        @foreach ($locales as $locale => $nativeName)
            <fieldset lang="{{ $locale }}" dir="{{ Locale::direction($locale) }}" class="space-y-4 rounded-lg border border-border bg-card p-6 shadow-sm">
                <legend class="px-1 text-lg font-semibold text-foreground">{{ $nativeName }}</legend>

                @foreach (['title' => __('Title'), 'description' => __('Description')] as $field => $label)
                    @php
                        $key = "$field.$locale";
                        $id = "$field-$locale";
                        $error = $errors->first($key);
                    @endphp
                    <div>
                        <label for="{{ $id }}" class="block text-sm font-medium text-foreground">
                            {{ $label }} <span class="text-destructive" aria-hidden="true">*</span>
                        </label>
                        @if ($field === 'title')
                            <input id="{{ $id }}" type="text" wire:model="{{ $key }}" maxlength="150" required
                                @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
                                @class([$control, 'border-destructive' => $error, 'border-input' => ! $error])>
                        @else
                            <textarea id="{{ $id }}" wire:model="{{ $key }}" rows="5" maxlength="5000" required
                                @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
                                @class([$control, 'border-destructive' => $error, 'border-input' => ! $error])></textarea>
                        @endif
                        @if ($error)
                            <p id="{{ $id }}-error" class="mt-1 text-sm text-destructive">{{ $error }}</p>
                        @endif
                    </div>
                @endforeach
            </fieldset>
        @endforeach

        <div class="space-y-5 rounded-lg border border-border bg-card p-6 shadow-sm">
            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="goal" class="block text-sm font-medium text-foreground">
                        {{ __('Goal') }} <span class="text-destructive" aria-hidden="true">*</span>
                    </label>
                    <div class="mt-1 flex" dir="ltr">
                        <input id="goal" type="text" inputmode="decimal" wire:model="goal" required autocomplete="off" placeholder="10000"
                            aria-describedby="{{ $errors->has('goal') ? 'goal-error' : 'goal-hint' }}"
                            @error('goal') aria-invalid="true" @enderror
                            @class([
                                'block min-h-11 w-full min-w-0 flex-1 rounded-l-md border bg-card px-3 py-2 text-base text-foreground',
                                'border-destructive' => $errors->has('goal'),
                                'border-input' => ! $errors->has('goal'),
                            ])>
                        <span class="inline-flex items-center rounded-r-md border border-l-0 border-input bg-muted px-3 text-sm font-medium text-muted-foreground">{{ $currency }}</span>
                    </div>
                    @error('goal')
                        <p id="goal-error" class="mt-1 text-sm text-destructive">{{ $message }}</p>
                    @else
                        <p id="goal-hint" class="mt-1 text-sm text-muted-foreground">{{ __('The amount you want to raise.') }}</p>
                    @enderror
                </div>

                <div>
                    <label for="ends_at" class="block text-sm font-medium text-foreground">{{ __('End date') }}</label>
                    <input id="ends_at" type="date" wire:model="ends_at" min="{{ now()->addDay()->format('Y-m-d') }}"
                        aria-describedby="{{ $errors->has('ends_at') ? 'ends_at-error' : 'ends_at-hint' }}"
                        @error('ends_at') aria-invalid="true" @enderror
                        @class([$control, 'border-destructive' => $errors->has('ends_at'), 'border-input' => ! $errors->has('ends_at')])>
                    @error('ends_at')
                        <p id="ends_at-error" class="mt-1 text-sm text-destructive">{{ $message }}</p>
                    @else
                        <p id="ends_at-hint" class="mt-1 text-sm text-muted-foreground">{{ __('Optional. Leave empty for an ongoing campaign.') }}</p>
                    @enderror
                </div>
            </div>

            <div>
                <label for="image" class="block text-sm font-medium text-foreground">{{ __('Image') }}</label>
                <p id="image-hint" class="text-sm text-muted-foreground">{{ __('Optional. PNG, JPG or WebP, up to 4 MB. A wide photo (16:9) looks best.') }}</p>

                @php
                    $preview = ! $errors->has('image') && $image?->isPreviewable() ? $image->temporaryUrl() : $existingImage;
                @endphp
                @if ($preview)
                    <img src="{{ $preview }}" alt="{{ __('Campaign image preview') }}" class="mt-3 aspect-video w-full max-w-sm rounded-md border border-border object-cover">
                @endif

                <input id="image" type="file" wire:model="image" accept="image/png,image/jpeg,image/webp"
                    @error('image') aria-invalid="true" aria-describedby="image-error" @else aria-describedby="image-hint" @enderror
                    @class([
                        'mt-3 block w-full rounded-md border bg-card p-2 text-sm text-foreground file:me-3 file:min-h-9 file:rounded-md file:border-0 file:bg-muted file:px-3 file:font-medium file:text-foreground hover:file:bg-border',
                        'border-destructive' => $errors->has('image'),
                        'border-input' => ! $errors->has('image'),
                    ])>
                <p wire:loading wire:target="image" class="mt-1 text-sm text-muted-foreground" role="status">{{ __('Uploading…') }}</p>
                @error('image') <p id="image-error" class="mt-1 text-sm text-destructive">{{ $message }}</p> @enderror

                @if ($existingImage && ! $image)
                    <button type="button" wire:click="removeImage" wire:confirm="{{ __('Remove the image?') }}"
                        class="mt-2 inline-flex min-h-11 items-center text-sm font-medium text-destructive underline underline-offset-2">{{ __('Remove image') }}</button>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-3">
            <a href="{{ route('tenant.campaigns') }}" class="inline-flex min-h-11 items-center rounded-md border border-input bg-card px-4 py-2 font-semibold text-foreground transition-colors duration-150 hover:bg-muted">{{ __('Cancel') }}</a>
            <x-button wire:loading.attr="disabled" wire:target="save,image">
                {{ $campaignId === null ? __('Save as draft') : __('Save changes') }}
            </x-button>
        </div>
    </form>
</div>
