<div class="mx-auto max-w-md">
    <h1 class="text-2xl font-bold text-foreground">{{ __('Create a supporter account') }}</h1>
    <p class="mt-1 text-muted-foreground">{{ __('Start your own fundraising page for a charity you care about. Gifts go straight to the charity.') }}</p>

    <form wire:submit="join" class="mt-6 space-y-5 rounded-lg border border-border bg-card p-6 shadow-sm">
        <x-field name="name" :label="__('Your name')" wire:model="name" required autofocus autocomplete="name"
            :hint="__('Shown on your fundraising page.')" />
        <x-field name="email" type="email" :label="__('Email')" wire:model="email" required autocomplete="email" dir="ltr" />
        <x-field name="password" type="password" :label="__('Password')" wire:model="password" required autocomplete="new-password" dir="ltr" />
        <x-field name="password_confirmation" type="password" :label="__('Confirm password')" wire:model="password_confirmation" required autocomplete="new-password" dir="ltr" />

        <x-button class="w-full" loading>{{ __('Create my account') }}</x-button>
    </form>

    <p class="mt-6 text-center text-sm text-muted-foreground">
        {{ __('Already have an account?') }}
        <a href="{{ route('login') }}" class="font-medium text-primary-ink underline underline-offset-2 hover:text-primary-ink-hover">{{ __('Log in') }}</a>
    </p>
    <p class="mt-2 text-center text-sm text-muted-foreground">
        {{ __('Running a charity?') }}
        <a href="{{ route('register') }}" class="font-medium text-primary-ink underline underline-offset-2 hover:text-primary-ink-hover">{{ __('Register your charity') }}</a>
    </p>
</div>
