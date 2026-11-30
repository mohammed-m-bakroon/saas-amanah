@php
    use App\Support\Locale;

    $card = 'space-y-5 rounded-lg border border-border bg-card p-6';
    $control = 'mt-1 block min-h-11 w-full rounded-md border bg-card px-3 py-2 text-base text-foreground';
    $existingCover = $this->tenant->site()->coverUrl();
@endphp

<div class="max-w-3xl">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-foreground">{{ __('Site') }}</h1>
            <p class="mt-1 text-muted-foreground">{{ __('Choose what donors see on your public site. Empty sections are hidden automatically.') }}</p>
        </div>
        <a href="{{ $this->tenant->url() }}" class="inline-flex min-h-11 items-center gap-2 font-medium text-primary underline underline-offset-2 hover:text-primary-hover">
            <x-icon name="external" class="rtl:-scale-x-100" />
            {{ __('View public site') }}
        </a>
    </div>

    <form wire:submit="save" class="mt-6 space-y-6">
        {{-- Hero --}}
        <section class="{{ $card }}" aria-labelledby="hero-heading">
            <div>
                <h2 id="hero-heading" class="text-lg font-semibold text-foreground">{{ __('Top of the page') }}</h2>
                <p class="text-sm text-muted-foreground">{{ __('The first thing visitors see: a cover photo, a headline and a short introduction.') }}</p>
            </div>

            <div>
                <label for="cover" class="block text-sm font-medium text-foreground">{{ __('Cover photo') }}</label>
                <p id="cover-hint" class="text-sm text-muted-foreground">{{ __('A wide photo of your work, at least 1600 pixels wide. PNG, JPG or WebP, up to 5 MB.') }}</p>

                @php
                    $preview = ! $errors->has('cover') && $cover?->isPreviewable() ? $cover->temporaryUrl() : $existingCover;
                @endphp
                @if ($preview)
                    <img src="{{ $preview }}" alt="{{ __('Cover photo preview') }}" class="mt-3 aspect-[21/9] w-full rounded-md border border-border object-cover">
                @endif

                <input id="cover" type="file" wire:model="cover" accept="image/png,image/jpeg,image/webp"
                    @error('cover') aria-invalid="true" aria-describedby="cover-error" @else aria-describedby="cover-hint" @enderror
                    @class([
                        'mt-3 block w-full rounded-md border bg-card p-2 text-sm text-foreground file:me-3 file:min-h-9 file:rounded-md file:border-0 file:bg-muted file:px-3 file:font-medium file:text-foreground hover:file:bg-border',
                        'border-destructive' => $errors->has('cover'),
                        'border-input' => ! $errors->has('cover'),
                    ])>
                <p wire:loading wire:target="cover" class="mt-1 text-sm text-muted-foreground" role="status">{{ __('Uploading…') }}</p>
                @error('cover') <p id="cover-error" class="mt-1 text-sm text-destructive">{{ $message }}</p> @enderror

                @if ($existingCover && ! $cover)
                    <button type="button" wire:click="removeCover" wire:confirm="{{ __('Remove the cover photo?') }}"
                        class="mt-2 inline-flex min-h-11 items-center text-sm font-medium text-destructive underline underline-offset-2">{{ __('Remove cover photo') }}</button>
                @endif
            </div>

            <x-translated-field name="headline" :label="__('Headline')" :max="120" :hint="__('One short sentence about what you do. Your charity name is shown above it.')" />
            <x-translated-field name="intro" :label="__('Introduction')" multiline :rows="2" :max="300" />
        </section>

        {{-- About --}}
        <section class="{{ $card }}" aria-labelledby="about-heading">
            <h2 id="about-heading" class="text-lg font-semibold text-foreground">{{ __('About') }}</h2>
            <x-translated-field name="about" :label="__('About text')" multiline :rows="6" :max="3000" :hint="__('Your mission and the people you help. Line breaks are kept.')" />
        </section>

        {{-- Impact numbers --}}
        <section class="{{ $card }}" aria-labelledby="impact-heading">
            <div>
                <h2 id="impact-heading" class="text-lg font-semibold text-foreground">{{ __('Impact numbers') }}</h2>
                <p class="text-sm text-muted-foreground">{{ __('Up to three numbers that show your work, for example "1,200" and "families helped".') }}</p>
            </div>

            @foreach ($stats as $i => $stat)
                @php($valueError = $errors->first("stats.$i.value"))
                <fieldset class="grid gap-3 border-t border-border pt-4 first-of-type:border-t-0 first-of-type:pt-0 md:grid-cols-[8rem_1fr_1fr]" wire:key="stat-{{ $i }}">
                    <legend class="sr-only">{{ __('Number :number', ['number' => $i + 1]) }}</legend>
                    <div>
                        <label for="stat-{{ $i }}-value" class="block text-sm text-muted-foreground">{{ __('Number') }}</label>
                        <input id="stat-{{ $i }}-value" type="text" wire:model="stats.{{ $i }}.value" maxlength="12" dir="ltr" placeholder="1,200"
                            @if ($valueError) aria-invalid="true" aria-describedby="stat-{{ $i }}-value-error" @endif
                            @class([$control, 'border-destructive' => $valueError, 'border-input' => ! $valueError])>
                        @if ($valueError) <p id="stat-{{ $i }}-value-error" class="mt-1 text-sm text-destructive">{{ $valueError }}</p> @endif
                    </div>
                    @foreach ($locales as $locale => $nativeName)
                        @php($labelError = $errors->first("stats.$i.label.$locale"))
                        <div lang="{{ $locale }}" dir="{{ Locale::direction($locale) }}">
                            <label for="stat-{{ $i }}-label-{{ $locale }}" class="block text-sm text-muted-foreground">{{ __('Label') }} ({{ $nativeName }})</label>
                            <input id="stat-{{ $i }}-label-{{ $locale }}" type="text" wire:model="stats.{{ $i }}.label.{{ $locale }}" maxlength="40"
                                @if ($labelError) aria-invalid="true" aria-describedby="stat-{{ $i }}-label-{{ $locale }}-error" @endif
                                @class([$control, 'border-destructive' => $labelError, 'border-input' => ! $labelError])>
                            @if ($labelError) <p id="stat-{{ $i }}-label-{{ $locale }}-error" class="mt-1 text-sm text-destructive">{{ $labelError }}</p> @endif
                        </div>
                    @endforeach
                </fieldset>
            @endforeach
        </section>

        {{-- Contact & social --}}
        <section class="{{ $card }}" aria-labelledby="contact-heading">
            <h2 id="contact-heading" class="text-lg font-semibold text-foreground">{{ __('Contact & social links') }}</h2>

            <div class="grid gap-4 md:grid-cols-3">
                @foreach (['phone' => [__('Phone'), 'tel', '+966 11 123 4567'], 'whatsapp' => [__('WhatsApp'), 'tel', '+966 50 123 4567'], 'email' => [__('Email'), 'email', 'info@example.org']] as $field => [$label, $type, $placeholder])
                    <div>
                        <label for="{{ $field }}" class="block text-sm font-medium text-foreground">{{ $label }}</label>
                        <input id="{{ $field }}" type="{{ $type }}" wire:model="{{ $field }}" dir="ltr" placeholder="{{ $placeholder }}" autocomplete="off"
                            @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror
                            @class([$control, 'border-destructive' => $errors->has($field), 'border-input' => ! $errors->has($field)])>
                        @error($field) <p id="{{ $field }}-error" class="mt-1 text-sm text-destructive">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </div>

            <x-translated-field name="address" :label="__('Address')" :max="200" />

            <fieldset class="space-y-3">
                <legend class="text-sm font-medium text-foreground">{{ __('Social links') }}</legend>
                <div class="grid gap-4 md:grid-cols-2">
                    @foreach ($networks as $network => $networkName)
                        <div>
                            <label for="social-{{ $network }}" class="block text-sm text-muted-foreground">{{ $networkName }}</label>
                            <input id="social-{{ $network }}" type="url" wire:model="social.{{ $network }}" dir="ltr" placeholder="https://" autocomplete="off"
                                @error("social.$network") aria-invalid="true" aria-describedby="social-{{ $network }}-error" @enderror
                                @class([$control, 'border-destructive' => $errors->has("social.$network"), 'border-input' => ! $errors->has("social.$network")])>
                            @error("social.$network") <p id="social-{{ $network }}-error" class="mt-1 text-sm text-destructive">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </div>
            </fieldset>
        </section>

        {{-- Section order and visibility --}}
        <section class="{{ $card }}" aria-labelledby="sections-heading">
            <div>
                <h2 id="sections-heading" class="text-lg font-semibold text-foreground">{{ __('Sections') }}</h2>
                <p class="text-sm text-muted-foreground">{{ __('Turn sections on or off and set their order. The top of the page always comes first.') }}</p>
            </div>

            <ol class="divide-y divide-border rounded-md border border-border">
                @foreach ($sections as $i => $section)
                    <li class="flex flex-wrap items-center gap-3 px-4 py-2" wire:key="section-{{ $section['key'] }}">
                        <label class="flex min-h-11 flex-1 cursor-pointer items-center gap-3">
                            <input type="checkbox" wire:model="sections.{{ $i }}.visible" class="size-5 accent-primary">
                            <span class="font-medium text-foreground">{{ $this->sectionLabel($section['key']) }}</span>
                        </label>
                        <div class="flex gap-1">
                            <button type="button" wire:click="moveUp({{ $i }})" @disabled($i === 0)
                                aria-label="{{ __('Move :section up', ['section' => $this->sectionLabel($section['key'])]) }}"
                                class="inline-flex size-11 items-center justify-center rounded-md border border-input bg-card text-foreground hover:bg-muted disabled:cursor-not-allowed disabled:opacity-40">
                                <x-icon name="chevron-down" class="rotate-180" />
                            </button>
                            <button type="button" wire:click="moveDown({{ $i }})" @disabled($i === count($sections) - 1)
                                aria-label="{{ __('Move :section down', ['section' => $this->sectionLabel($section['key'])]) }}"
                                class="inline-flex size-11 items-center justify-center rounded-md border border-input bg-card text-foreground hover:bg-muted disabled:cursor-not-allowed disabled:opacity-40">
                                <x-icon name="chevron-down" />
                            </button>
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>

        <div class="sticky bottom-0 -mx-4 flex flex-wrap items-center justify-end gap-3 border-t border-border bg-background/95 px-4 py-3 backdrop-blur lg:-mx-8 lg:px-8">
            <div aria-live="polite" class="me-auto">
                @if ($status)
                    <p class="text-sm font-medium text-success" role="status">{{ $status }}</p>
                @elseif ($errors->any())
                    <p class="text-sm font-medium text-destructive" role="alert">{{ __('Some fields need your attention. Check the messages above.') }}</p>
                @endif
            </div>
            <x-button wire:loading.attr="disabled" wire:target="save,cover">{{ __('Save changes') }}</x-button>
        </div>
    </form>
</div>
