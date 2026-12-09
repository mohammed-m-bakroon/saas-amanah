<div class="mx-auto max-w-md">
    <h1 class="text-2xl font-bold text-foreground">{{ __('Log in') }}</h1>

    <form wire:submit="login" class="mt-6 space-y-5 rounded-lg border border-border bg-card p-6 shadow-sm">
        <x-field name="email" type="email" :label="__('Email')" wire:model="email" required autofocus autocomplete="email" dir="ltr" />
        <x-field name="password" type="password" :label="__('Password')" wire:model="password" required autocomplete="current-password" dir="ltr" />

        <label class="flex min-h-11 items-center gap-3 text-sm text-foreground">
            <input type="checkbox" wire:model="remember" class="size-5 rounded border-input accent-primary-ink">
            {{ __('Remember me') }}
        </label>

        <x-button class="w-full" loading>{{ __('Log in') }}</x-button>
    </form>

    @if ($demoAvailable)
        <div class="mt-6 flex flex-wrap items-center gap-4 rounded-lg border border-border bg-card p-5 shadow-sm">
            <div class="min-w-0 flex-1">
                <h2 class="font-semibold text-foreground">{{ __('Just looking?') }}</h2>
                <p class="mt-1 text-sm text-muted-foreground">{{ __('Open the dashboard of a demo charity, no account needed. You can look at every page; nothing can be changed.') }}</p>
            </div>
            <x-button type="button" variant="secondary" wire:click="enterDemo" wire:target="enterDemo" loading>{{ __('Try the demo') }}</x-button>
        </div>
    @endif

    <p class="mt-6 text-center text-sm text-muted-foreground">
        {{ __('New here?') }}
        <a href="{{ route('register') }}" class="font-medium text-primary-ink underline underline-offset-2 hover:text-primary-ink-hover">{{ __('Register your charity') }}</a>
    </p>
    <p class="mt-2 text-center text-sm text-muted-foreground">
        {{ __('Fundraising for a charity?') }}
        <a href="{{ route('join') }}" class="font-medium text-primary-ink underline underline-offset-2 hover:text-primary-ink-hover">{{ __('Create a supporter account') }}</a>
    </p>
</div>
