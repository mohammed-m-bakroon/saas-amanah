@php
    use App\Domain\Donations\Enums\DonationFrequency;
    use App\Support\Money;

    $currency = $campaign->currency;
    $oldAmount = (string) old('amount', $presets[1] ?? $presets[0] ?? '');
    $oldCustom = (string) old('custom_amount', '');
    $oldFrequency = old('frequency', DonationFrequency::Once->value);
    $isPreset = $oldCustom === '' && in_array((int) $oldAmount, $presets, true);
    $choice = 'flex min-h-14 cursor-pointer items-center justify-center rounded-3xl border border-input bg-card px-4 py-2 text-lg font-semibold text-foreground transition-colors duration-150
               hover:border-site has-[:checked]:border-site has-[:checked]:bg-site has-[:checked]:text-on-site
               has-[:focus-visible]:outline has-[:focus-visible]:outline-3 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-ring';
    $donateButton = 'inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-full bg-gold px-6 py-3 text-lg font-bold text-on-gold shadow-sm transition-colors duration-150 hover:bg-gold-hover';
@endphp
{{--
    The gift form (FR-14 → FR-18), shared by the campaign page and supporters' fundraising pages.
    Expects $tenant, $campaign, $presets and $action (where the form posts).
--}}
@error('donation')
    <p class="mt-4 rounded-2xl bg-destructive/10 p-3 text-sm font-medium text-destructive ring-1 ring-destructive/20" role="alert">{{ $message }}</p>
@enderror

<form method="POST" action="{{ $action }}" class="mt-5 space-y-6" novalidate
    x-data="{ custom: @js($oldCustom) }">
    @csrf

    <fieldset>
        <legend class="font-semibold text-foreground">{{ __('How often?') }}</legend>
        <div class="mt-2 grid grid-cols-2 gap-2">
            @foreach (DonationFrequency::cases() as $frequency)
                <label class="{{ $choice }}">
                    <input type="radio" name="frequency" value="{{ $frequency->value }}" class="sr-only" @checked($oldFrequency === $frequency->value)>
                    {{ $frequency->label() }}
                </label>
            @endforeach
        </div>
        @error('frequency')
            <p class="mt-2 text-sm text-destructive">{{ $message }}</p>
        @enderror
    </fieldset>

    <fieldset aria-describedby="amount-hint @error('amount') amount-error @enderror">
        <legend class="font-semibold text-foreground">{{ __('Amount') }}</legend>
        <div class="mt-2 grid grid-cols-2 gap-2">
            @foreach ($presets as $preset)
                <label class="{{ $choice }}">
                    <input type="radio" name="amount" value="{{ $preset }}" class="sr-only"
                        @checked($isPreset && (int) $oldAmount === $preset) x-on:change="custom = ''">
                    {{ Money::formatWhole($preset, $currency) }}
                </label>
            @endforeach
        </div>

        <label for="custom_amount" class="mt-4 block text-sm font-medium text-foreground">{{ __('Or another amount') }}</label>
        <div class="mt-1 flex items-center rounded-3xl border border-input bg-card focus-within:outline focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-ring">
            <span class="ps-4 text-sm font-medium text-muted-foreground" aria-hidden="true">{{ $currency }}</span>
            <input id="custom_amount" name="custom_amount" type="text" inputmode="numeric" autocomplete="off"
                x-model="custom"
                x-on:input="$root.querySelectorAll('input[name=amount]').forEach(radio => radio.checked = false)"
                value="{{ $oldCustom }}"
                class="min-h-12 w-full rounded-2xl bg-transparent px-3 text-lg text-foreground focus:outline-none">
        </div>
        <p id="amount-hint" class="mt-1 text-sm text-muted-foreground">
            {{ __('Whole amounts from :min to :max.', [
                'min' => Money::formatWhole((int) config('donations.minimum_amount'), $currency),
                'max' => Money::formatWhole((int) config('donations.maximum_amount'), $currency),
            ]) }}
        </p>
        @error('amount')
            <p id="amount-error" class="mt-1 text-sm font-medium text-destructive">{{ $message }}</p>
        @enderror
    </fieldset>

    {{-- FR-18 --}}
    <div class="flex items-start gap-3">
        <input id="anonymous" name="anonymous" type="checkbox" value="1" @checked(old('anonymous'))
            aria-describedby="anonymous-hint"
            class="mt-1 size-5 shrink-0 rounded border-input accent-site">
        <div>
            <label for="anonymous" class="font-medium text-foreground">{{ __('Don’t show my name publicly') }}</label>
            <p id="anonymous-hint" class="text-sm text-muted-foreground">{{ __(':charity still sees your name, and you still get a receipt.', ['charity' => $tenant->name]) }}</p>
        </div>
    </div>

    <button type="submit" class="{{ $donateButton }}">{{ __('Donate') }}</button>

    <ul class="space-y-2 text-sm text-muted-foreground">
        @if ($tenant->site()->registrationNumber())
            <li class="flex items-start gap-2 font-semibold text-foreground">
                <x-icon name="check-badge" class="mt-0.5 size-4 shrink-0 text-success" />
                <span>{{ __('Registered charity: :number', ['number' => $tenant->site()->registrationNumber()]) }}</span>
            </li>
        @endif
        <li class="flex items-start gap-2">
            <x-icon name="lock" class="mt-0.5 size-4 shrink-0 text-success" />
            <span>{{ __('You pay securely on Stripe. Your card details never reach :charity or :platform.', ['charity' => $tenant->name, 'platform' => config('app.name')]) }}</span>
        </li>
        <li class="flex items-start gap-2">
            <x-icon name="envelope-open" class="mt-0.5 size-4 shrink-0 text-success" />
            <span>{{ __('You get a receipt by email right after you give.') }}</span>
        </li>
        <li class="flex items-start gap-2">
            <x-icon name="arrow-path" class="mt-0.5 size-4 shrink-0 text-success" />
            <span>{{ __('Monthly gifts are charged on the same day each month until you stop them.') }}</span>
        </li>
    </ul>
    <p class="text-xs text-muted-foreground">
        {!! __('By giving you accept the :terms and the :privacy.', [
            'terms' => '<a href="'.e(route('tenant.terms')).'" class="underline underline-offset-2 hover:text-foreground">'.e(__('Terms of giving')).'</a>',
            'privacy' => '<a href="'.e(route('tenant.privacy')).'" class="underline underline-offset-2 hover:text-foreground">'.e(__('Privacy policy')).'</a>',
        ]) !!}
    </p>
</form>
