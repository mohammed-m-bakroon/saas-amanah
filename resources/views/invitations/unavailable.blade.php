<x-layouts.app :title="__('Invitation no longer valid')">
    <div class="mx-auto max-w-md rounded-lg bg-white p-6 text-center shadow-sm">
        <h1 class="text-2xl font-bold">{{ __('Invitation no longer valid') }}</h1>
        <p class="mt-3 text-gray-700">
            @if ($invitation->isAccepted())
                {{ __('This invitation has already been used.') }}
            @else
                {{ __('This invitation has expired. Ask the charity to send you a new one.') }}
            @endif
        </p>
        <a href="{{ route('login') }}" class="mt-6 inline-block font-medium text-[var(--brand-primary)] underline">{{ __('Log in') }}</a>
    </div>
</x-layouts.app>
