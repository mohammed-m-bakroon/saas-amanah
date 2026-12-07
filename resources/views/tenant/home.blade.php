@php
    $headline = $site->text('headline');
    $intro = $site->text('intro');
    $cover = $site->coverUrl();
    $sections = $site->visibleSections();
    $showCampaignsLink = in_array('campaigns', $sections, true) && $campaigns->isNotEmpty();
    $campaignCount = trans_choice(':count campaign is raising donations now.|:count campaigns are raising donations now.', $campaigns->count());

    // Top bar links to the sections this charity shows (and that have content).
    $nav = array_filter([
        '#campaigns' => $showCampaignsLink ? __('Campaigns') : null,
        '#about-heading' => in_array('about', $sections, true) && $site->text('about') !== '' ? __('About') : null,
        '#faq' => in_array('faq', $sections, true) ? __('Questions') : null,
        '#contact-heading' => in_array('contact', $sections, true) && $site->hasContact() ? __('Contact') : null,
    ]);
@endphp
<x-layouts.public :description="$intro !== '' ? $intro : ($headline !== '' ? $headline : $campaignCount)" :nav="$nav" :image="$cover" :schema="$schema">
    <x-slot:hero>
        @if ($cover)
            {{-- Photo-led hero: a dark gradient keeps white text readable on any photo. --}}
            <section class="relative isolate flex min-h-[26rem] items-end overflow-hidden bg-foreground sm:min-h-[32rem]">
                <img src="{{ $cover }}" alt="" width="1920" height="820" fetchpriority="high"
                    class="absolute inset-0 -z-10 size-full object-cover">
                <div class="absolute inset-0 -z-10 bg-gradient-to-t from-black/80 via-black/45 to-black/10"></div>
                <div class="mx-auto w-full max-w-6xl px-4 pb-12 pt-24 text-white sm:pb-16">
                    @include('tenant.site.hero-text', ['onDark' => true])
                </div>
            </section>
        @else
            {{-- No photo: a calm light band with the charity's color as a thin accent line. --}}
            <section class="border-b border-border bg-card">
                <div class="mx-auto max-w-6xl px-4 pb-14 pt-12 sm:pb-20 sm:pt-16">
                    <span class="mb-6 block h-1.5 w-16 rounded-full bg-[var(--brand-primary)]" aria-hidden="true"></span>
                    @include('tenant.site.hero-text', ['onDark' => false])
                </div>
            </section>
        @endif
    </x-slot:hero>

    <div class="space-y-16 sm:space-y-20">
        @foreach ($sections as $section)
            @include('tenant.site.'.$section)
        @endforeach
    </div>
</x-layouts.public>
