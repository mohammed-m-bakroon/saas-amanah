@php
    use App\Http\Controllers\Tenant\FundraiserController;
    use App\Support\Money;
@endphp
{{-- Peer-to-peer: a signed-in supporter starts their own fundraising page under a campaign. --}}
<x-layouts.public :title="__('Start a fundraising page')">
    <nav aria-label="{{ __('Breadcrumb') }}" class="mb-6 text-sm">
        <ol class="flex flex-wrap items-center gap-1 text-muted-foreground">
            <li><a href="{{ $tenant->url() }}" class="inline-flex min-h-11 items-center hover:text-foreground hover:underline">{{ $tenant->name }}</a></li>
            <li aria-hidden="true"><x-icon name="chevron-down" class="size-4 -rotate-90 rtl:rotate-90" /></li>
            <li><a href="{{ route('tenant.donate', $campaign) }}" class="inline-flex min-h-11 items-center hover:text-foreground hover:underline">{{ $campaign->title }}</a></li>
        </ol>
    </nav>

    <div class="mx-auto max-w-2xl">
        <h1 class="text-3xl font-black tracking-tight text-foreground sm:text-4xl">{{ __('Start a fundraising page') }}</h1>
        <p class="mt-3 text-lg text-muted-foreground">{{ __('For the campaign “:campaign” by :charity. Gifts on your page go straight to the charity and count toward the campaign.', ['campaign' => $campaign->title, 'charity' => $tenant->name]) }}</p>

        <div class="mt-8 rounded-3xl border border-border/60 bg-card p-6 shadow-soft sm:p-8">
            @if ($unavailable !== null)
                <p class="rounded-2xl bg-muted p-4 text-foreground" role="status">{{ $unavailable }}</p>
                <a href="{{ route('tenant.donate', $campaign) }}" class="mt-4 inline-flex min-h-11 items-center font-semibold text-foreground underline underline-offset-4">{{ __('Back to the campaign') }}</a>
            @else
                @error('fundraiser')
                    <p class="mb-6 rounded-2xl bg-destructive/10 p-3 text-sm font-medium text-destructive ring-1 ring-destructive/20" role="alert">{{ $message }}</p>
                @enderror

                <form method="POST" action="{{ route('tenant.fundraisers.store', $campaign) }}" class="space-y-6" novalidate>
                    @csrf

                    <x-field name="display_name" :label="__('Name shown on your page')" :value="old('display_name')" maxlength="60"
                        :placeholder="auth()->user()->name"
                        :hint="__('Optional. Leave it empty to show “:name”. For example: “The Mostafa family”.', ['name' => auth()->user()->name])" />

                    <x-field name="title" :label="__('Page title')" :value="old('title')" required maxlength="120"
                        :hint="__('For example: “My birthday fundraiser for winter clothes”.')" />

                    <div>
                        <label for="goal" class="block text-sm font-medium text-foreground">{{ __('Your goal') }}</label>
                        <div class="mt-1 flex items-center rounded-md border bg-card {{ $errors->has('goal') ? 'border-destructive' : 'border-input' }}">
                            <span class="ps-3 text-sm font-medium text-muted-foreground" aria-hidden="true">{{ $campaign->currency }}</span>
                            <input id="goal" name="goal" type="text" inputmode="numeric" autocomplete="off" required value="{{ old('goal') }}"
                                aria-describedby="{{ $errors->has('goal') ? 'goal-error' : 'goal-hint' }}" @error('goal') aria-invalid="true" @enderror
                                class="block min-h-11 w-full min-w-0 flex-1 rounded-md bg-transparent px-3 py-2 text-base text-foreground">
                        </div>
                        @error('goal')
                            <p id="goal-error" class="mt-1 text-sm text-destructive">{{ $message }}</p>
                        @else
                            <p id="goal-hint" class="mt-1 text-sm text-muted-foreground">
                                {{ __('How much you hope to raise, from :min to :max.', [
                                    'min' => Money::formatWhole(FundraiserController::MIN_GOAL, $campaign->currency),
                                    'max' => Money::formatWhole(FundraiserController::MAX_GOAL, $campaign->currency),
                                ]) }}
                            </p>
                        @enderror
                    </div>

                    <div>
                        <label for="story" class="block text-sm font-medium text-foreground">{{ __('Your story') }}</label>
                        <textarea id="story" name="story" rows="7" required maxlength="2000"
                            aria-describedby="{{ $errors->has('story') ? 'story-error' : 'story-hint' }}" @error('story') aria-invalid="true" @enderror
                            class="mt-1 block w-full rounded-md border bg-card px-3 py-2 text-base text-foreground {{ $errors->has('story') ? 'border-destructive' : 'border-input' }}">{{ old('story') }}</textarea>
                        @error('story')
                            <p id="story-error" class="mt-1 text-sm text-destructive">{{ $message }}</p>
                        @else
                            <p id="story-hint" class="mt-1 text-sm text-muted-foreground">{{ __('Why this cause matters to you. Your friends give because of you.') }}</p>
                        @enderror
                    </div>

                    @if ($campaign->fundraisers_need_approval)
                        <p class="flex items-start gap-2 text-sm text-muted-foreground">
                            <x-icon name="clock" class="mt-0.5 size-4 shrink-0" />
                            <span>{{ __(':charity checks new pages before they go public.', ['charity' => $tenant->name]) }}</span>
                        </p>
                    @endif

                    <button type="submit" class="inline-flex min-h-12 w-full items-center justify-center rounded-full bg-gold px-6 py-3 text-lg font-bold text-on-gold transition-colors duration-150 hover:bg-gold-hover">
                        {{ __('Create my page') }}
                    </button>
                </form>
            @endif
        </div>
    </div>
</x-layouts.public>
