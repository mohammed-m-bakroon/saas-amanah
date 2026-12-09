<x-layouts.app>
    <section class="mx-auto max-w-2xl py-16 text-center">
        <h1 class="text-4xl font-bold text-foreground">{{ __('Online donations for your charity') }}</h1>
        <p class="mt-4 text-lg text-muted-foreground">
            {{ __('Your own donation site and dashboard on your own address, ready in minutes.') }}
        </p>
        <div class="mt-8 flex flex-wrap justify-center gap-4">
            <a href="{{ route('register') }}" class="inline-flex min-h-11 items-center rounded-full bg-accent px-5 py-3 font-semibold text-on-accent transition-colors duration-150 hover:bg-accent-hover">
                {{ __('Register your charity') }}
            </a>
            <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center rounded-md border border-input bg-card px-5 py-3 font-semibold text-foreground transition-colors duration-150 hover:bg-muted">
                {{ __('Log in') }}
            </a>
        </div>
        @php
            $demo = \App\Domain\Platform\DemoCharity::find();
        @endphp
        @if ($demo)
            <p class="mt-6 text-sm text-muted-foreground">
                {{ __('Want to see it first?') }}
                <a href="{{ $demo->url() }}" class="font-medium text-primary-ink underline underline-offset-2 hover:text-primary-ink-hover">{{ __('Visit a demo charity site') }}</a>
                ·
                <a href="{{ route('login') }}" class="font-medium text-primary-ink underline underline-offset-2 hover:text-primary-ink-hover">{{ __('Try its dashboard') }}</a>
            </p>
        @endif
    </section>
</x-layouts.app>
