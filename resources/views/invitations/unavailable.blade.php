<x-layouts.app :title="__('Invitation no longer valid')">
    <div class="mx-auto max-w-md rounded-lg border border-border bg-card p-6 text-center shadow-sm">
        <h1 class="text-2xl font-bold text-foreground">{{ __('Invitation no longer valid') }}</h1>
        <p class="mt-3 text-muted-foreground">
            @if ($invitation->isAccepted())
                {{ __('This invitation has already been used.') }}
            @else
                {{ __('This invitation has expired. Ask the charity to send you a new one.') }}
            @endif
        </p>
        <a href="{{ route('login') }}" class="mt-6 inline-flex min-h-11 items-center font-medium text-primary-ink underline underline-offset-2 hover:text-primary-ink-hover">{{ __('Log in') }}</a>
    </div>
</x-layouts.app>
