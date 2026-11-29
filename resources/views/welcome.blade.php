<x-layouts.app>
    <section class="mx-auto max-w-2xl py-16 text-center">
        <h1 class="text-4xl font-bold text-gray-900">{{ __('Online donations for your charity') }}</h1>
        <p class="mt-4 text-lg text-gray-600">
            {{ __('Your own donation site and dashboard on your own address, ready in minutes.') }}
        </p>
        <div class="mt-8 flex justify-center gap-4">
            <a href="{{ route('register') }}" class="rounded-md bg-emerald-700 px-5 py-3 font-semibold text-white hover:bg-emerald-800">
                {{ __('Register your charity') }}
            </a>
            <a href="{{ route('login') }}" class="rounded-md border border-gray-300 bg-white px-5 py-3 font-semibold text-gray-800 hover:bg-gray-50">
                {{ __('Log in') }}
            </a>
        </div>
    </section>
</x-layouts.app>
