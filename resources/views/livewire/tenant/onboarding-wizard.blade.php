@php
    $labels = [
        'logo' => __('Logo'),
        'colors' => __('Colors'),
        'currency' => __('Currency'),
        'locale' => __('Language'),
    ];
    $current = $this->currentStep();
    $isLast = $step === count(\App\Livewire\Tenant\OnboardingWizard::STEPS);
@endphp

<div class="mx-auto max-w-xl">
    <h1 class="text-2xl font-bold">{{ __('Set up your charity') }}</h1>
    <p class="mt-1 text-sm text-gray-600">{{ __('Step :current of :total', ['current' => $step, 'total' => count($labels)]) }}</p>

    <ol class="mt-4 grid grid-cols-4 gap-2 text-center text-xs font-medium">
        @foreach (\App\Livewire\Tenant\OnboardingWizard::STEPS as $index => $key)
            <li @class([
                'rounded-full border-b-4 pb-1',
                'border-[var(--brand-primary)] text-gray-900' => $index + 1 <= $step,
                'border-gray-200 text-gray-400' => $index + 1 > $step,
            ]) @if ($index + 1 === $step) aria-current="step" @endif>
                {{ $labels[$key] }}
            </li>
        @endforeach
    </ol>

    <form wire:submit="next" class="mt-6 space-y-5 rounded-lg bg-white p-6 shadow-sm">
        @if ($current === 'logo')
            <div>
                <label for="logo" class="block text-sm font-medium text-gray-700">
                    {{ __('Logo') }}
                    @unless ($this->tenant->logoPath())<span class="text-red-600" aria-hidden="true">*</span>@endunless
                </label>
                <p class="text-xs text-gray-500">{{ __('PNG, JPG or WebP, up to 2 MB.') }}</p>

                @php
                    $preview = ! $errors->has('logo') && $logo?->isPreviewable() ? $logo->temporaryUrl() : $this->tenant->logoUrl();
                @endphp
                @if ($preview)
                    <img src="{{ $preview }}" alt="{{ __('Logo') }}" class="mt-3 h-20 w-auto rounded border border-gray-200 bg-white object-contain p-1">
                @endif

                <input id="logo" type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp"
                    @error('logo') aria-invalid="true" aria-describedby="logo-error" @enderror
                    @class([
                        'mt-3 block w-full rounded-md border p-2 text-sm',
                        'border-red-500 bg-red-50' => $errors->has('logo'),
                        'border-gray-300' => ! $errors->has('logo'),
                    ])>
                <div wire:loading wire:target="logo" class="mt-1 text-xs text-gray-500">{{ __('Uploading…') }}</div>
                @error('logo') <p id="logo-error" class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror

                @if ($this->tenant->logoPath() && ! $logo)
                    <button type="button" wire:click="removeLogo" class="mt-2 text-sm text-red-700 underline">{{ __('Remove logo') }}</button>
                @endif
            </div>
        @elseif ($current === 'colors')
            <div class="grid gap-5 sm:grid-cols-2">
                @foreach (['primary_color' => __('Main color'), 'secondary_color' => __('Accent color')] as $field => $label)
                    <div>
                        <label for="{{ $field }}" class="block text-sm font-medium text-gray-700">
                            {{ $label }} <span class="text-red-600" aria-hidden="true">*</span>
                        </label>
                        <div class="mt-1 flex items-center gap-2" dir="ltr">
                            <input type="color" wire:model.live="{{ $field }}" aria-label="{{ $label }}" class="h-10 w-12 cursor-pointer rounded border border-gray-300">
                            <input id="{{ $field }}" type="text" wire:model.live.debounce.400ms="{{ $field }}" maxlength="7" placeholder="#000000"
                                @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror
                                @class([
                                    'block w-full rounded-md border px-3 py-2 font-mono text-sm shadow-sm',
                                    'border-red-500 bg-red-50' => $errors->has($field),
                                    'border-gray-300' => ! $errors->has($field),
                                ])>
                        </div>
                        @error($field) <p id="{{ $field }}-error" class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </div>

            @if (preg_match(\App\Domain\Tenancy\Models\Tenant::HEX_COLOR, $primary_color) && preg_match(\App\Domain\Tenancy\Models\Tenant::HEX_COLOR, $secondary_color))
                <div class="rounded-md border border-gray-200 p-4">
                    <p class="text-xs text-gray-500">{{ __('Preview') }}</p>
                    <div class="mt-2 flex items-center gap-3">
                        <span class="rounded-md px-4 py-2 font-semibold text-white" style="background-color: {{ $primary_color }}">{{ __('Donate now') }}</span>
                        <span class="h-3 flex-1 rounded-full" style="background-color: {{ $secondary_color }}"></span>
                    </div>
                </div>
            @endif
        @elseif ($current === 'currency')
            <div>
                <label for="currency" class="block text-sm font-medium text-gray-700">{{ __('Currency') }}</label>
                <p class="text-xs text-gray-500">{{ __('Donations to your charity are collected in this currency.') }}</p>
                <select id="currency" wire:model="currency" dir="ltr" class="mt-2 block w-full rounded-md border border-gray-300 px-3 py-2 shadow-sm">
                    @foreach ($currencies as $code)
                        <option value="{{ $code }}">{{ $code }}</option>
                    @endforeach
                </select>
                @error('currency') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
        @else
            <fieldset>
                <legend class="block text-sm font-medium text-gray-700">{{ __('Default language') }}</legend>
                <p class="text-xs text-gray-500">{{ __('Visitors see your site in this language first.') }}</p>
                <div class="mt-2 space-y-2">
                    @foreach ($locales as $code => $nativeName)
                        <label class="flex items-center gap-2">
                            <input type="radio" wire:model="locale" value="{{ $code }}" name="locale">
                            <span lang="{{ $code }}">{{ $nativeName }}</span>
                        </label>
                    @endforeach
                </div>
                @error('locale') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </fieldset>
        @endif

        <div class="flex items-center justify-between border-t border-gray-100 pt-4">
            @if ($step > 1)
                <button type="button" wire:click="back" class="text-sm font-medium text-gray-700 hover:text-gray-900">{{ __('Back') }}</button>
            @else
                <span></span>
            @endif

            <button type="submit" wire:loading.attr="disabled" wire:target="next,logo"
                class="rounded-md bg-[var(--brand-primary)] px-5 py-2 font-semibold text-white hover:opacity-90 disabled:opacity-60">
                {{ $isLast ? __('Finish') : __('Next') }}
            </button>
        </div>
    </form>
</div>
