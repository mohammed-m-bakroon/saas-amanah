<x-layouts.app :title="__('Verify your email')">
    <div class="mx-auto max-w-md rounded-lg bg-white p-6 shadow-sm">
        <h1 class="text-2xl font-bold">{{ __('Verify your email') }}</h1>
        <p class="mt-3 text-gray-700">
            {{ __('We sent a verification link to :email. Click it to activate your charity.', ['email' => auth()->user()->email]) }}
        </p>

        @if (session('status') === 'verification-link-sent')
            <p class="mt-4 rounded-md bg-emerald-50 p-3 text-sm text-emerald-800">{{ __('A new verification link has been sent.') }}</p>
        @endif

        <form method="POST" action="{{ route('verification.send') }}" class="mt-6">
            @csrf
            <button type="submit" class="rounded-md bg-emerald-700 px-4 py-2 font-semibold text-white hover:bg-emerald-800">
                {{ __('Resend verification email') }}
            </button>
        </form>
    </div>
</x-layouts.app>
