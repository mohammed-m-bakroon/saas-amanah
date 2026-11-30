<div class="mx-auto max-w-md">
    <h1 class="text-2xl font-bold text-foreground">{{ __('Log in') }}</h1>

    <form wire:submit="login" class="mt-6 space-y-5 rounded-lg border border-border bg-card p-6 shadow-sm">
        <x-field name="email" type="email" :label="__('Email')" wire:model="email" required autofocus autocomplete="email" dir="ltr" />
        <x-field name="password" type="password" :label="__('Password')" wire:model="password" required autocomplete="current-password" dir="ltr" />

        <label class="flex min-h-11 items-center gap-3 text-sm text-foreground">
            <input type="checkbox" wire:model="remember" class="size-5 rounded border-input accent-primary">
            {{ __('Remember me') }}
        </label>

        <x-button class="w-full" loading>{{ __('Log in') }}</x-button>
    </form>

    <p class="mt-6 text-center text-sm text-muted-foreground">
        {{ __('New here?') }}
        <a href="{{ route('register') }}" class="font-medium text-primary underline underline-offset-2 hover:text-primary-hover">{{ __('Register your charity') }}</a>
    </p>
</div>
