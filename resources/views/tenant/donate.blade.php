@php
    use App\Domain\Donations\Enums\DonationFrequency;
    use App\Support\Money;

    $currency = $campaign->currency;
    $oldAmount = (string) old('amount', $presets[1] ?? $presets[0] ?? '');
    $oldCustom = (string) old('custom_amount', '');
    $oldFrequency = old('frequency', DonationFrequency::Once->value);
    $isPreset = $oldCustom === '' && in_array((int) $oldAmount, $presets, true);
    $choice = 'flex min-h-12 cursor-pointer items-center justify-center rounded-xl border border-input bg-card px-4 py-2 font-semibold text-foreground transition-colors duration-150
               hover:border-[var(--brand-primary)] has-[:checked]:border-[var(--brand-primary)] has-[:checked]:bg-[var(--brand-primary)] has-[:checked]:text-[var(--brand-on-primary)]
               has-[:focus-visible]:outline has-[:focus-visible]:outline-3 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-ring';
@endphp
<x-layouts.public :title="$campaign->title" :description="\Illuminate\Support\Str::limit($campaign->description, 160)">
    <div class="grid gap-10 lg:grid-cols-[1.2fr_1fr] lg:items-start">
        {{-- The campaign --}}
        <article aria-labelledby="campaign-title">
            <a href="{{ $tenant->url() }}#campaigns" class="inline-flex min-h-11 items-center text-sm font-medium text-muted-foreground underline underline-offset-4 hover:text-foreground">
                {{ __('All campaigns of :charity', ['charity' => $tenant->name]) }}
            </a>
            @if ($campaign->imageUrl())
                <img src="{{ $campaign->imageUrl() }}" alt="" width="1280" height="720" fetchpriority="high"
                    class="mt-4 aspect-video w-full rounded-xl bg-muted object-cover">
            @endif
            <h1 id="campaign-title" class="mt-6 text-3xl font-bold leading-snug text-foreground sm:text-4xl">{{ $campaign->title }}</h1>

            <div class="mt-6 rounded-xl border border-border bg-card p-6 shadow-sm">
                <livewire:public.campaign-progress :campaign="$campaign" />
                @if ($campaign->ends_at)
                    <p class="mt-3 text-sm text-muted-foreground">{{ __('Ends on :date', ['date' => $campaign->ends_at->translatedFormat('j F Y')]) }}</p>
                @endif
            </div>

            <div class="mt-8 whitespace-pre-line text-lg text-foreground">{{ $campaign->description }}</div>
        </article>

        {{-- The gift --}}
        <section class="rounded-xl border border-border bg-card p-6 shadow-sm lg:sticky lg:top-24" aria-labelledby="donate-heading">
            <h2 id="donate-heading" class="text-2xl font-bold text-foreground">{{ __('Make a donation') }}</h2>

            @if (! $canDonate)
                <p class="mt-4 rounded-xl bg-muted p-4 text-foreground" role="status">
                    {{ $campaign->isOpenForDonations()
                        ? __(':charity is not taking online donations yet. Please check back soon.', ['charity' => $tenant->name])
                        : __('This campaign has ended. Thank you to everyone who gave.') }}
                </p>
            @else
                @error('donation')
                    <p class="mt-4 rounded-xl bg-destructive/10 p-3 text-sm font-medium text-destructive ring-1 ring-destructive/20" role="alert">{{ $message }}</p>
                @enderror

                <form method="POST" action="{{ route('tenant.donate.start', $campaign) }}" class="mt-5 space-y-6" novalidate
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
                        <div class="mt-1 flex items-center rounded-xl border border-input bg-card focus-within:outline focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-ring">
                            <span class="ps-4 text-sm font-medium text-muted-foreground" aria-hidden="true">{{ $currency }}</span>
                            <input id="custom_amount" name="custom_amount" type="text" inputmode="numeric" autocomplete="off"
                                x-model="custom"
                                x-on:input="$root.querySelectorAll('input[name=amount]').forEach(radio => radio.checked = false)"
                                value="{{ $oldCustom }}"
                                class="min-h-12 w-full rounded-xl bg-transparent px-3 text-lg text-foreground focus:outline-none">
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
                            class="mt-1 size-5 shrink-0 rounded border-input accent-[var(--brand-primary)]">
                        <div>
                            <label for="anonymous" class="font-medium text-foreground">{{ __('Don’t show my name publicly') }}</label>
                            <p id="anonymous-hint" class="text-sm text-muted-foreground">{{ __(':charity still sees your name, and you still get a receipt.', ['charity' => $tenant->name]) }}</p>
                        </div>
                    </div>

                    <button type="submit" class="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-lg bg-[var(--brand-primary)] px-6 py-3 text-lg font-bold text-[var(--brand-on-primary)] transition-opacity duration-150 hover:opacity-90">
                        {{ __('Donate') }}
                    </button>

                    <p class="flex items-start gap-2 text-sm text-muted-foreground">
                        <x-icon name="check-circle" class="mt-0.5 size-4 shrink-0 text-success" />
                        <span>{{ __('You pay securely on Stripe. Your card details never reach :charity or :platform.', ['charity' => $tenant->name, 'platform' => config('app.name')]) }}</span>
                    </p>
                    <p class="text-sm text-muted-foreground">{{ __('Monthly gifts are charged on the same day each month until you stop them.') }}</p>
                </form>
            @endif
        </section>
    </div>
</x-layouts.public>
