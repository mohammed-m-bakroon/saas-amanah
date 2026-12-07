@php($about = $site->text('about'))
@if ($about !== '')
    <section aria-labelledby="about-heading" class="scroll-mt-24 grid gap-6 rounded-3xl border border-border/60 bg-card p-6 shadow-soft sm:p-10 md:grid-cols-[minmax(0,16rem)_1fr] md:gap-12">
        <div>
            <span class="mb-4 block h-1 w-10 rounded-full bg-[var(--brand-primary)]" aria-hidden="true"></span>
            <h2 id="about-heading" class="text-2xl font-bold text-foreground sm:text-3xl">{{ __('About :charity', ['charity' => $tenant->name]) }}</h2>
        </div>
        <p class="max-w-prose whitespace-pre-line text-lg leading-loose text-foreground">{{ $about }}</p>
    </section>
@endif
