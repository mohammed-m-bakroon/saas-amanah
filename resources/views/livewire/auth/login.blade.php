<div class="mx-auto max-w-md">
    <h1 class="text-2xl font-bold">{{ __('Log in') }}</h1>

    <form wire:submit="login" class="mt-6 space-y-4 rounded-lg bg-white p-6 shadow-sm">
        <x-field name="email" type="email" :label="__('Email')" wire:model="email" required autofocus autocomplete="email" dir="ltr" />
        <x-field name="password" type="password" :label="__('Password')" wire:model="password" required autocomplete="current-password" dir="ltr" />

        <label class="flex items-center gap-2 text-sm text-gray-700">
            <input type="checkbox" wire:model="remember" class="rounded border-gray-300">
            {{ __('Remember me') }}
        </label>

        <button type="submit" wire:loading.attr="disabled"
            class="w-full rounded-md bg-emerald-700 px-4 py-2 font-semibold text-white hover:bg-emerald-800 disabled:opacity-60">
            {{ __('Log in') }}
        </button>
    </form>

    <p class="mt-4 text-center text-sm text-gray-600">
        {{ __('New here?') }}
        <a href="{{ route('register') }}" class="font-medium text-emerald-700 underline">{{ __('Register your charity') }}</a>
    </p>
</div>
