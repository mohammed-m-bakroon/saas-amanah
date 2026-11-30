@php
    $headline = $site->text('headline');
    $intro = $site->text('intro');
    $cover = $site->coverUrl();
    $sections = $site->visibleSections();
    $showCampaignsLink = in_array('campaigns', $sections, true) && $campaigns->isNotEmpty();
    $campaignCount = trans_choice(':count campaign is raising donations now.|:count campaigns are raising donations now.', $campaigns->count());
@endphp
<x-layouts.public :description="$intro !== '' ? $intro : ($headline !== '' ? $headline : $campaignCount)">
    <x-slot:hero>
        @if ($cover)
            {{-- Photo-led hero: a dark gradient keeps white text readable on any photo. --}}
            <section class="relative isolate flex min-h-[26rem] items-end overflow-hidden border-b-4 border-[var(--brand-secondary)] bg-foreground sm:min-h-[34rem]">
                <img src="{{ $cover }}" alt="" width="1920" height="820" fetchpriority="high"
                    class="absolute inset-0 -z-10 size-full object-cover">
                <div class="absolute inset-0 -z-10 bg-gradient-to-t from-black/80 via-black/45 to-black/10"></div>
                <div class="mx-auto w-full max-w-6xl px-4 pb-12 pt-24 text-white sm:pb-16">
                    @include('tenant.site.hero-text', ['onDark' => true])
                </div>
            </section>
        @else
            <section class="border-b-4 border-[var(--brand-secondary)] bg-[var(--brand-primary)] text-[var(--brand-on-primary)]">
                <div class="mx-auto max-w-6xl px-4 pb-14 pt-10 sm:pb-20 sm:pt-14">
                    @include('tenant.site.hero-text', ['onDark' => false])
                </div>
            </section>
        @endif
    </x-slot:hero>

    <div class="space-y-20">
        @foreach ($sections as $section)
            @include('tenant.site.'.$section)
        @endforeach
    </div>
</x-layouts.public>
