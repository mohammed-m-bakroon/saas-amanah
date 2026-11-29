<x-layouts.app :title="__('Join :charity', ['charity' => $tenant->name])">
    <div class="mx-auto max-w-md rounded-lg bg-white p-6 shadow-sm">
        <h1 class="text-2xl font-bold">{{ __('Join :charity', ['charity' => $tenant->name]) }}</h1>
        <p class="mt-2 text-gray-700">
            {{ __('You were invited as :role.', ['role' => $invitation->role->label()]) }}
        </p>

        {{-- Same signed URL: the signature is checked again on POST. --}}
        <form method="POST" action="{{ request()->fullUrl() }}" class="mt-6 space-y-4">
            @csrf

            @if ($mode === 'register')
                <p class="text-sm text-gray-600">{{ __('Create your account to accept the invitation.') }}</p>

                <div>
                    <label class="block text-sm font-medium text-gray-700">{{ __('Email') }}</label>
                    <p class="mt-1 rounded-md bg-gray-100 px-3 py-2 text-gray-700" dir="ltr">{{ $invitation->email }}</p>
                </div>

                <x-field name="name" :label="__('Your name')" value="{{ old('name') }}" required autofocus autocomplete="name" />
                <x-field name="password" type="password" :label="__('Password')" required autocomplete="new-password" dir="ltr" />
                <x-field name="password_confirmation" type="password" :label="__('Confirm password')" required autocomplete="new-password" dir="ltr" />
            @endif

            <button type="submit" class="w-full rounded-md bg-[var(--brand-primary)] px-4 py-2 font-semibold text-white hover:opacity-90">
                {{ __('Accept invitation') }}
            </button>
        </form>
    </div>
</x-layouts.app>
