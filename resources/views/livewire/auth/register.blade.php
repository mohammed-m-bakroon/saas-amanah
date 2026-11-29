<div class="mx-auto max-w-md">
    <h1 class="text-2xl font-bold">{{ __('Register your charity') }}</h1>
    <p class="mt-1 text-sm text-gray-600">{{ __('Get your donation site and dashboard in minutes.') }}</p>

    <form wire:submit="register" class="mt-6 space-y-4 rounded-lg bg-white p-6 shadow-sm">
        <x-field name="charity_name" :label="__('Charity name')" wire:model="charity_name" required autofocus />

        <div>
            <label for="subdomain" class="block text-sm font-medium text-gray-700">{{ __('Site address') }}</label>
            <div class="mt-1 flex" dir="ltr">
                <input id="subdomain" type="text" wire:model.blur="subdomain" required autocomplete="off" spellcheck="false"
                    class="block w-full min-w-0 flex-1 rounded-l-md border border-gray-300 px-3 py-2 shadow-sm focus:border-emerald-600 focus:outline-none focus:ring-1 focus:ring-emerald-600">
                <span class="inline-flex items-center rounded-r-md border border-l-0 border-gray-300 bg-gray-100 px-3 text-sm text-gray-600">
                    .{{ config('tenancy.central_domain') }}
                </span>
            </div>
            @error('subdomain')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @else
                <p class="mt-1 text-xs text-gray-500">{{ __('Lowercase letters, numbers and hyphens.') }}</p>
            @enderror
        </div>

        <x-field name="name" :label="__('Your name')" wire:model="name" required autocomplete="name" />
        <x-field name="email" type="email" :label="__('Email')" wire:model="email" required autocomplete="email" dir="ltr" />
        <x-field name="password" type="password" :label="__('Password')" wire:model="password" required autocomplete="new-password" dir="ltr" />
        <x-field name="password_confirmation" type="password" :label="__('Confirm password')" wire:model="password_confirmation" required autocomplete="new-password" dir="ltr" />

        <button type="submit" wire:loading.attr="disabled"
            class="w-full rounded-md bg-emerald-700 px-4 py-2 font-semibold text-white hover:bg-emerald-800 disabled:opacity-60">
            {{ __('Create my charity') }}
        </button>
    </form>

    <p class="mt-4 text-center text-sm text-gray-600">
        {{ __('Already have an account?') }}
        <a href="{{ route('login') }}" class="font-medium text-emerald-700 underline">{{ __('Log in') }}</a>
    </p>
</div>
