<x-layouts.public :title="__('Thank you')">
    <div class="mx-auto max-w-2xl text-center">
        <span class="mx-auto flex size-16 items-center justify-center rounded-full bg-success-bg text-success">
            <x-icon name="check-circle" class="size-9" />
        </span>
        <h1 class="mt-6 text-3xl font-bold text-foreground sm:text-4xl">{{ __('Thank you for your donation!') }}</h1>
        <p class="mt-3 text-lg text-muted-foreground">
            {{ __('Your gift to “:campaign” went through. It appears in the total below within a minute.', ['campaign' => $campaign->title]) }}
        </p>
        <p class="mt-2 text-muted-foreground">{{ __('Your receipt is on its way to your email.') }}</p>

        <div class="mt-10 rounded-xl border border-border bg-card p-6 text-start shadow-sm">
            <livewire:public.campaign-progress :campaign="$campaign" />
        </div>

        <div class="mt-10 flex flex-wrap justify-center gap-3">
            <a href="{{ route('tenant.donate', $campaign) }}" class="inline-flex min-h-11 items-center rounded-lg border border-border bg-card px-4 py-2 font-semibold text-foreground hover:bg-canvas">
                {{ __('Back to the campaign') }}
            </a>
            <a href="{{ $tenant->url() }}" class="inline-flex min-h-11 items-center rounded-lg border border-border bg-card px-4 py-2 font-semibold text-foreground hover:bg-canvas">
                {{ __('Visit :charity', ['charity' => $tenant->name]) }}
            </a>
        </div>
    </div>
</x-layouts.public>
