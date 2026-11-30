<x-layouts.app :title="__('Join :charity', ['charity' => $tenant->name])">
    <div class="mx-auto max-w-md rounded-lg border border-border bg-card p-6 shadow-sm">
        <h1 class="text-2xl font-bold text-foreground">{{ __('Join :charity', ['charity' => $tenant->name]) }}</h1>
        <p class="mt-2 text-muted-foreground">
            {{ __('You were invited as :role.', ['role' => $invitation->role->label()]) }}
        </p>

        {{-- Same signed URL: the signature is checked again on POST. --}}
        <form method="POST" action="{{ request()->fullUrl() }}" class="mt-6 space-y-5">
            @csrf

            @if ($mode === 'register')
                <p class="text-sm text-muted-foreground">{{ __('Create your account to accept the invitation.') }}</p>

                <div>
                    <p class="block text-sm font-medium text-foreground">{{ __('Email') }}</p>
                    <p class="mt-1 rounded-md bg-muted px-3 py-2 text-foreground" dir="ltr">{{ $invitation->email }}</p>
                </div>

                <x-field name="name" :label="__('Your name')" value="{{ old('name') }}" required autofocus autocomplete="name" />
                <x-field name="password" type="password" :label="__('Password')" required autocomplete="new-password" dir="ltr" />
                <x-field name="password_confirmation" type="password" :label="__('Confirm password')" required autocomplete="new-password" dir="ltr" />
            @endif

            <x-button class="w-full">{{ __('Accept invitation') }}</x-button>
        </form>
    </div>
</x-layouts.app>
