<x-layouts.app :title="__('Wrong account')">
    <div class="mx-auto max-w-md rounded-lg border border-border bg-card p-6 text-center shadow-sm">
        <h1 class="text-2xl font-bold text-foreground">{{ __('Wrong account') }}</h1>
        <p class="mt-3 text-muted-foreground">
            {{ __('This invitation is for :email. Log out, then open the link again.', ['email' => $invitation->email]) }}
        </p>
        <form method="POST" action="{{ route('logout') }}" class="mt-6">
            @csrf
            <x-button>{{ __('Log out') }}</x-button>
        </form>
    </div>
</x-layouts.app>
