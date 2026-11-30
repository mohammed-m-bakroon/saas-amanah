<x-layouts.app :title="__('Verify your email')">
    <div class="mx-auto max-w-md rounded-lg border border-border bg-card p-6 shadow-sm">
        <h1 class="text-2xl font-bold text-foreground">{{ __('Verify your email') }}</h1>
        <p class="mt-3 text-foreground">
            {{ __('We sent a verification link to :email. Click it to activate your charity.', ['email' => auth()->user()->email]) }}
        </p>

        @if (session('status') === 'verification-link-sent')
            <p role="status" class="mt-4 rounded-md bg-success-bg p-3 text-sm text-success">{{ __('A new verification link has been sent.') }}</p>
        @endif

        <form method="POST" action="{{ route('verification.send') }}" class="mt-6">
            @csrf
            <x-button>{{ __('Resend verification email') }}</x-button>
        </form>
    </div>
</x-layouts.app>
