<x-layouts.app :title="__('Wrong account')">
    <div class="mx-auto max-w-md rounded-lg bg-white p-6 text-center shadow-sm">
        <h1 class="text-2xl font-bold">{{ __('Wrong account') }}</h1>
        <p class="mt-3 text-gray-700">
            {{ __('This invitation is for :email. Log out, then open the link again.', ['email' => $invitation->email]) }}
        </p>
        <form method="POST" action="{{ route('logout') }}" class="mt-6">
            @csrf
            <button type="submit" class="rounded-md bg-[var(--brand-primary)] px-4 py-2 font-semibold text-white hover:opacity-90">{{ __('Log out') }}</button>
        </form>
    </div>
</x-layouts.app>
