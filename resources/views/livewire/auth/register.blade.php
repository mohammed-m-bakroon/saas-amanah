<div class="mx-auto max-w-md">
    <h1 class="text-2xl font-bold text-foreground">{{ __('Register your charity') }}</h1>
    <p class="mt-1 text-muted-foreground">{{ __('Get your donation site and dashboard in minutes.') }}</p>

    <form wire:submit="register" class="mt-6 space-y-5 rounded-lg border border-border bg-card p-6 shadow-sm">
        <x-field name="charity_name" :label="__('Charity name')" wire:model="charity_name" required autofocus />

        <div>
            <label for="subdomain" class="block text-sm font-medium text-foreground">{{ __('Site address') }}</label>
            {{-- Always LTR: the address reads "name.domain" in every language. --}}
            <div class="mt-1 flex" dir="ltr">
                <input id="subdomain" type="text" wire:model.blur="subdomain" required autocomplete="off" spellcheck="false"
                    aria-describedby="{{ $errors->has('subdomain') ? 'subdomain-error' : 'subdomain-hint' }}"
                    @error('subdomain') aria-invalid="true" @enderror
                    @class([
                        'block min-h-11 w-full min-w-0 flex-1 rounded-l-md border bg-card px-3 py-2 text-base text-foreground',
                        'border-destructive' => $errors->has('subdomain'),
                        'border-input' => ! $errors->has('subdomain'),
                    ])>
                <span class="inline-flex items-center rounded-r-md border border-l-0 border-input bg-muted px-3 text-sm text-muted-foreground">
                    .{{ config('tenancy.central_domain') }}
                </span>
            </div>
            @error('subdomain')
                <p id="subdomain-error" class="mt-1 text-sm text-destructive">{{ $message }}</p>
            @else
                <p id="subdomain-hint" class="mt-1 text-sm text-muted-foreground">{{ __('Lowercase letters, numbers and hyphens.') }}</p>
            @enderror
        </div>

        <x-field name="name" :label="__('Your name')" wire:model="name" required autocomplete="name" />
        <x-field name="email" type="email" :label="__('Email')" wire:model="email" required autocomplete="email" dir="ltr" />
        <x-field name="password" type="password" :label="__('Password')" wire:model="password" required autocomplete="new-password" dir="ltr" />
        <x-field name="password_confirmation" type="password" :label="__('Confirm password')" wire:model="password_confirmation" required autocomplete="new-password" dir="ltr" />

        <x-button variant="accent" class="w-full" loading>{{ __('Create my charity') }}</x-button>
    </form>

    <p class="mt-6 text-center text-sm text-muted-foreground">
        {{ __('Already have an account?') }}
        <a href="{{ route('login') }}" class="font-medium text-primary-ink underline underline-offset-2 hover:text-primary-ink-hover">{{ __('Log in') }}</a>
    </p>
</div>
