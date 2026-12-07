@php
    use App\Support\Locale;

    $existingCover = $this->tenant->site()->coverUrl();
    $preview = ! $errors->has('cover') && $cover?->isPreviewable() ? $cover->temporaryUrl() : $existingCover;
    $impactDescription = __('Up to three numbers that show your work, for example "1,200" and "families helped".');
@endphp

<div class="max-w-5xl">
    <x-page-header :title="__('Site')" :description="__('Choose what donors see on your public site. Empty sections are hidden automatically.')">
        <x-slot:actions>
            <a href="{{ $this->tenant->url() }}" class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-border bg-card px-4 py-2 text-sm font-semibold text-foreground transition-colors duration-150 hover:bg-canvas">
                <x-icon name="external" class="size-4 rtl:-scale-x-100" />
                {{ __('View public site') }}
            </a>
        </x-slot:actions>
    </x-page-header>

    <form wire:submit="save" class="mt-8 space-y-8">
        <x-form.section :heading="__('Top of the page')" :description="__('The first thing visitors see: a cover photo, a headline and a short introduction.')">
            <x-form.file id="cover" :label="__('Cover photo')" wire:model="cover" aspect="aspect-[21/9]"
                :hint="__('A wide photo of your work, at least 1600 pixels wide. PNG, JPG or WebP, up to 5 MB.')"
                :preview="$preview" :preview-alt="__('Cover photo preview')">
                @if ($existingCover && ! $cover)
                    <button type="button" wire:click="removeCover" wire:confirm="{{ __('Remove the cover photo?') }}"
                        class="mt-2 inline-flex min-h-11 items-center gap-1 text-sm font-medium text-destructive hover:underline">
                        <x-icon name="trash" class="size-4" />
                        {{ __('Remove cover photo') }}
                    </button>
                @endif
            </x-form.file>

            <x-translated-field name="headline" :label="__('Headline')" :max="120" :hint="__('One short sentence about what you do. Your charity name is shown above it.')" />
            <x-translated-field name="intro" :label="__('Introduction')" multiline :rows="2" :max="300" />
        </x-form.section>

        <x-form.section :heading="__('Trust')" :description="__('Donors see your live totals, how giving works, and these trust signs under the top of the page.')">
            <x-form.input id="registration_number" :label="__('Registration or licence number')" wire:model="registrationNumber" prefix-icon="shield"
                :hint="__('Your official charity registration number, shown as “Registered charity”. Leave empty if you prefer not to show it.')" autocomplete="off" />
        </x-form.section>

        <x-form.section :heading="__('About')" :description="__('Your mission and the people you help. Line breaks are kept.')">
            <x-translated-field name="about" :label="__('About text')" multiline :rows="6" :max="3000" />
        </x-form.section>

        <x-form.section :heading="__('Impact numbers')" :description="$impactDescription">
            @foreach ($stats as $i => $stat)
                <fieldset wire:key="stat-{{ $i }}" @class(['grid gap-4 md:grid-cols-[9rem_1fr_1fr]', 'border-t border-border pt-6' => ! $loop->first])>
                    <legend class="sr-only">{{ __('Number :number', ['number' => $i + 1]) }}</legend>
                    <x-form.input :id="'stat-'.$i.'-value'" :label="__('Number')" wire:model="stats.{{ $i }}.value" maxlength="12" dir="ltr" placeholder="1,200" />
                    @foreach ($locales as $locale => $nativeName)
                        <div lang="{{ $locale }}" dir="{{ Locale::direction($locale) }}">
                            <x-form.input :id="'stat-'.$i.'-label-'.$locale" :label="__('Label').' ('.$nativeName.')'" wire:model="stats.{{ $i }}.label.{{ $locale }}" maxlength="40" />
                        </div>
                    @endforeach
                </fieldset>
            @endforeach
        </x-form.section>

        <x-form.section :heading="__('Questions')" :description="__('Your own questions and answers, in both languages. Standard questions about receipts, monthly gifts and safe payment are always shown after yours.')">
            @foreach ($faq as $i => $item)
                <fieldset wire:key="faq-{{ $i }}" @class(['space-y-4', 'border-t border-border/60 pt-6' => ! $loop->first])>
                    <legend class="text-sm font-semibold text-foreground">{{ __('Question :number', ['number' => $i + 1]) }}</legend>
                    <div class="grid gap-4 md:grid-cols-2">
                        @foreach ($locales as $locale => $nativeName)
                            <div lang="{{ $locale }}" dir="{{ Locale::direction($locale) }}" class="space-y-3">
                                <x-form.input :id="'faq-'.$i.'-question-'.$locale" :label="__('Question').' ('.$nativeName.')'" wire:model="faq.{{ $i }}.question.{{ $locale }}" maxlength="200" />
                                <x-form.textarea :id="'faq-'.$i.'-answer-'.$locale" :label="__('Answer').' ('.$nativeName.')'" wire:model="faq.{{ $i }}.answer.{{ $locale }}" :rows="3" maxlength="1500" />
                            </div>
                        @endforeach
                    </div>
                    <button type="button" wire:click="removeQuestion({{ $i }})"
                        class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-destructive hover:underline">
                        <x-icon name="trash" class="size-4" />{{ __('Remove question :number', ['number' => $i + 1]) }}
                    </button>
                </fieldset>
            @endforeach

            @if (count($faq) < \App\Domain\Tenancy\SiteContent::MAX_FAQ)
                <button type="button" wire:click="addQuestion"
                    class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-dashed border-input px-4 text-sm font-semibold text-foreground transition-colors duration-150 hover:bg-muted">
                    <x-icon name="plus" class="size-4" />{{ __('Add a question') }}
                </button>
            @endif
        </x-form.section>

        <x-form.section :heading="__('Contact & social links')" :description="__('Shown at the bottom of your site. Leave empty what you do not use.')">
            <div class="grid gap-6 md:grid-cols-3">
                <x-form.input id="phone" type="tel" :label="__('Phone')" wire:model="phone" prefix-icon="phone" dir="ltr" placeholder="+966 11 123 4567" autocomplete="off" />
                <x-form.input id="whatsapp" type="tel" :label="__('WhatsApp')" wire:model="whatsapp" prefix-icon="chat" dir="ltr" placeholder="+966 50 123 4567" autocomplete="off" />
                <x-form.input id="email" type="email" :label="__('Email')" wire:model="email" prefix-icon="mail" dir="ltr" placeholder="info@example.org" autocomplete="off" />
            </div>

            <x-translated-field name="address" :label="__('Address')" :max="200" />

            <fieldset class="space-y-3">
                <legend class="text-sm font-medium leading-6 text-foreground">{{ __('Social links') }}</legend>
                <div class="grid gap-4 md:grid-cols-2" dir="ltr">
                    @foreach ($networks as $network => $networkName)
                        <x-form.input :id="'social-'.$network" type="url" :label="$networkName" wire:model="social.{{ $network }}" prefix-icon="globe" placeholder="https://{{ $network }}.com/…" autocomplete="off" />
                    @endforeach
                </div>
            </fieldset>
        </x-form.section>

        <x-form.section :heading="__('Sections')" :description="__('Turn sections on or off and set their order. The top of the page always comes first.')">
            <ol class="divide-y divide-border overflow-hidden rounded-xl ring-1 ring-foreground/10">
                @foreach ($sections as $i => $section)
                    @php($sectionName = $this->sectionLabel($section['key']))
                    <li class="flex flex-wrap items-center gap-3 bg-card px-4 py-1" wire:key="section-{{ $section['key'] }}">
                        <span class="w-6 text-center text-sm font-medium text-muted-foreground" aria-hidden="true">{{ $i + 1 }}</span>
                        <div class="flex-1">
                            <x-form.toggle :id="'section-'.$section['key']" :label="$sectionName" wire:model="sections.{{ $i }}.visible" />
                        </div>
                        <div class="flex gap-1">
                            <button type="button" wire:click="moveUp({{ $i }})" @disabled($i === 0)
                                aria-label="{{ __('Move :section up', ['section' => $sectionName]) }}"
                                class="inline-flex size-11 items-center justify-center rounded-xl text-muted-foreground hover:bg-muted hover:text-foreground disabled:cursor-not-allowed disabled:opacity-30">
                                <x-icon name="chevron-down" class="rotate-180" />
                            </button>
                            <button type="button" wire:click="moveDown({{ $i }})" @disabled($i === count($sections) - 1)
                                aria-label="{{ __('Move :section down', ['section' => $sectionName]) }}"
                                class="inline-flex size-11 items-center justify-center rounded-xl text-muted-foreground hover:bg-muted hover:text-foreground disabled:cursor-not-allowed disabled:opacity-30">
                                <x-icon name="chevron-down" />
                            </button>
                        </div>
                    </li>
                @endforeach
            </ol>
        </x-form.section>

        <x-form.actions>
            <x-button loading wire:target="save,cover">{{ __('Save changes') }}</x-button>
            <div aria-live="polite">
                @if ($status)
                    <p class="flex items-center gap-1 text-sm font-medium text-success" role="status"><x-icon name="check-circle" class="size-5" />{{ $status }}</p>
                @elseif ($errors->any())
                    <p class="flex items-center gap-1 text-sm font-medium text-destructive" role="alert"><x-icon name="warning" class="size-5" />{{ __('Some fields need your attention. Check the messages above.') }}</p>
                @endif
            </div>
        </x-form.actions>
    </form>
</div>
