@php($about = $site->text('about'))
@if ($about !== '')
    <section aria-labelledby="about-heading" class="grid gap-6 md:grid-cols-[minmax(0,16rem)_1fr] md:gap-12">
        <h2 id="about-heading" class="text-2xl font-bold text-foreground sm:text-3xl">{{ __('About :charity', ['charity' => $tenant->name]) }}</h2>
        <p class="max-w-prose whitespace-pre-line text-lg leading-loose text-foreground">{{ $about }}</p>
    </section>
@endif
