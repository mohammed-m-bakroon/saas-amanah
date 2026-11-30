@php
    $labels = [
        'logo' => __('Logo'),
        'colors' => __('Colors'),
        'currency' => __('Currency'),
        'locale' => __('Language'),
    ];
    $current = $this->currentStep();
    $isLast = $step === count(\App\Livewire\Tenant\OnboardingWizard::STEPS);
    $control = 'mt-2 block min-h-11 w-full rounded-md border bg-card px-3 py-2 text-base text-foreground';
@endphp

<div class="mx-auto max-w-xl">
    <h1 class="text-2xl font-bold text-foreground">{{ __('Set up your charity') }}</h1>
    <p class="mt-1 text-sm text-muted-foreground">{{ __('Step :current of :total', ['current' => $step, 'total' => count($labels)]) }}</p>

    {{-- The step bar shows the charity's own color (decorative: the text carries the meaning). --}}
    <ol class="mt-4 grid grid-cols-4 gap-2 text-center text-xs font-medium">
        @foreach (\App\Livewire\Tenant\OnboardingWizard::STEPS as $index => $key)
            <li @class([
                'border-b-4 pb-1',
                'border-[var(--brand-primary)] text-foreground' => $index + 1 <= $step,
                'border-border text-muted-foreground' => $index + 1 > $step,
            ]) @if ($index + 1 === $step) aria-current="step" @endif>
                {{ $labels[$key] }}
            </li>
        @endforeach
    </ol>

    <form wire:submit="next" class="mt-6 space-y-5 rounded-lg border border-border bg-card p-6 shadow-sm">
        @if ($current === 'logo')
            <div>
                <label for="logo" class="block text-sm font-medium text-foreground">
                    {{ __('Logo') }}
                    @unless ($this->tenant->logoPath())<span class="text-destructive" aria-hidden="true">*</span>@endunless
                </label>
                <p id="logo-hint" class="text-sm text-muted-foreground">{{ __('PNG, JPG or WebP, up to 2 MB.') }}</p>

                @php
                    $preview = ! $errors->has('logo') && $logo?->isPreviewable() ? $logo->temporaryUrl() : $this->tenant->logoUrl();
                @endphp
                @if ($preview)
                    <img src="{{ $preview }}" alt="{{ __('Logo') }}" class="mt-3 h-20 w-auto rounded-md border border-border bg-card object-contain p-1">
                @endif

                <input id="logo" type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp"
                    @error('logo') aria-invalid="true" aria-describedby="logo-error" @else aria-describedby="logo-hint" @enderror
                    @class([
                        'mt-3 block w-full rounded-md border bg-card p-2 text-sm text-foreground file:me-3 file:min-h-9 file:rounded-md file:border-0 file:bg-muted file:px-3 file:font-medium file:text-foreground hover:file:bg-border',
                        'border-destructive' => $errors->has('logo'),
                        'border-input' => ! $errors->has('logo'),
                    ])>
                <p wire:loading wire:target="logo" class="mt-1 text-sm text-muted-foreground" role="status">{{ __('Uploading…') }}</p>
                @error('logo') <p id="logo-error" class="mt-1 text-sm text-destructive">{{ $message }}</p> @enderror

                @if ($this->tenant->logoPath() && ! $logo)
                    <button type="button" wire:click="removeLogo" class="mt-2 inline-flex min-h-11 items-center text-sm font-medium text-destructive underline underline-offset-2">{{ __('Remove logo') }}</button>
                @endif
            </div>
        @elseif ($current === 'colors')
            <div class="grid gap-5 sm:grid-cols-2">
                @foreach (['primary_color' => __('Main color'), 'secondary_color' => __('Accent color')] as $field => $label)
                    <div>
                        <label for="{{ $field }}" class="block text-sm font-medium text-foreground">
                            {{ $label }} <span class="text-destructive" aria-hidden="true">*</span>
                        </label>
                        <div class="mt-1 flex items-center gap-2" dir="ltr">
                            <input type="color" wire:model.live="{{ $field }}" aria-label="{{ $label }}" class="h-11 w-12 shrink-0 cursor-pointer rounded-md border border-input bg-card p-1">
                            <input id="{{ $field }}" type="text" wire:model.live.debounce.400ms="{{ $field }}" maxlength="7" placeholder="#000000"
                                @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror
                                @class([
                                    'block min-h-11 w-full rounded-md border bg-card px-3 py-2 font-mono text-base text-foreground',
                                    'border-destructive' => $errors->has($field),
                                    'border-input' => ! $errors->has($field),
                                ])>
                        </div>
                        @error($field) <p id="{{ $field }}-error" class="mt-1 text-sm text-destructive">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </div>

            @if (preg_match(\App\Domain\Tenancy\Models\Tenant::HEX_COLOR, $primary_color) && preg_match(\App\Domain\Tenancy\Models\Tenant::HEX_COLOR, $secondary_color))
                <div class="rounded-md border border-border bg-muted p-4">
                    <p class="text-sm text-muted-foreground">{{ __('Preview') }}</p>
                    <div class="mt-2 flex items-center gap-3">
                        <span class="rounded-md px-4 py-2 font-semibold text-white" style="background-color: {{ $primary_color }}">{{ __('Donate now') }}</span>
                        <span class="h-3 flex-1 rounded-full" style="background-color: {{ $secondary_color }}"></span>
                    </div>
                </div>
            @endif
        @elseif ($current === 'currency')
            <div>
                <label for="currency" class="block text-sm font-medium text-foreground">{{ __('Currency') }}</label>
                <p id="currency-hint" class="text-sm text-muted-foreground">{{ __('Donations to your charity are collected in this currency.') }}</p>
                <select id="currency" wire:model="currency" dir="ltr" aria-describedby="currency-hint"
                    @class([$control, 'border-destructive' => $errors->has('currency'), 'border-input' => ! $errors->has('currency')])>
                    @foreach ($currencies as $code)
                        <option value="{{ $code }}">{{ $code }}</option>
                    @endforeach
                </select>
                @error('currency') <p class="mt-1 text-sm text-destructive">{{ $message }}</p> @enderror
            </div>
        @else
            <fieldset>
                <legend class="block text-sm font-medium text-foreground">{{ __('Default language') }}</legend>
                <p class="text-sm text-muted-foreground">{{ __('Visitors see your site in this language first.') }}</p>
                <div class="mt-2 space-y-1">
                    @foreach ($locales as $code => $nativeName)
                        <label class="flex min-h-11 cursor-pointer items-center gap-3">
                            <input type="radio" wire:model="locale" value="{{ $code }}" name="locale" class="size-5 accent-primary">
                            <span lang="{{ $code }}">{{ $nativeName }}</span>
                        </label>
                    @endforeach
                </div>
                @error('locale') <p class="mt-1 text-sm text-destructive">{{ $message }}</p> @enderror
            </fieldset>
        @endif

        <div class="flex items-center justify-between border-t border-border pt-4">
            @if ($step > 1)
                <x-button type="button" variant="secondary" wire:click="back">{{ __('Back') }}</x-button>
            @else
                <span></span>
            @endif

            <x-button wire:loading.attr="disabled" wire:target="next,logo">
                {{ $isLast ? __('Finish') : __('Next') }}
            </x-button>
        </div>
    </form>
</div>
