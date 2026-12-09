<x-layouts.app :title="__('Your charities')">
    <div class="mx-auto max-w-md">
        <h1 class="text-2xl font-bold text-foreground">{{ __('Your charities') }}</h1>
        <p class="mt-1 text-sm text-muted-foreground">{{ __('Choose the charity you want to work on.') }}</p>

        <ul class="mt-6 space-y-3">
            @foreach (auth()->user()->tenants()->orderBy('name')->get() as $charity)
                <li>
                    <a href="{{ $charity->url('dashboard') }}" class="flex min-h-11 flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-card p-4 shadow-sm transition-colors duration-150 hover:border-primary-ink hover:bg-muted">
                        <span class="font-semibold text-foreground">{{ $charity->name }}</span>
                        <span class="text-sm text-muted-foreground" dir="ltr">{{ $charity->subdomain }}.{{ config('tenancy.central_domain') }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
</x-layouts.app>
