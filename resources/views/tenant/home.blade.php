@php
    $headline = $site->text('headline');
    $intro = $site->text('intro');
    $cover = $site->coverUrl();
    $sections = $site->visibleSections();
    // The newest open campaign is the hero's card, so a visitor sees something to give to before scrolling.
    $featured = $campaigns->first();
    // "See all campaigns" only when the list holds more than the card already shows.
    $showCampaignsLink = in_array('campaigns', $sections, true) && $campaigns->count() > 1;
    $campaignCount = trans_choice(':count campaign is raising donations now.|:count campaigns are raising donations now.', $campaigns->count());

    // Top bar links to the sections this charity shows (and that have content).
    $nav = array_filter([
        '#campaigns' => in_array('campaigns', $sections, true) && $campaigns->isNotEmpty() ? __('Campaigns') : null,
        '#about-heading' => in_array('about', $sections, true) && $site->text('about') !== '' ? __('About') : null,
        '#faq' => in_array('faq', $sections, true) ? __('Questions') : null,
        '#contact-heading' => in_array('contact', $sections, true) && $site->hasContact() ? __('Contact') : null,
    ]);

    $heroInner = 'mx-auto grid w-full max-w-6xl items-end gap-10 px-4 lg:gap-14';
    $heroGrid = $featured ? 'lg:grid-cols-[minmax(0,1fr)_25rem]' : '';
@endphp
<x-layouts.public :description="$intro !== '' ? $intro : ($headline !== '' ? $headline : $campaignCount)" :nav="$nav" :image="$cover" :schema="$schema">
    <x-slot:hero>
        @if ($cover)
            {{-- Photo-led hero: a dark gradient keeps white text readable on any photo. --}}
            <section class="relative isolate overflow-hidden bg-site-deep">
                <img src="{{ $cover }}" alt="" width="1920" height="820" fetchpriority="high"
                    class="absolute inset-0 -z-10 size-full object-cover">
                <div class="absolute inset-0 -z-10 bg-gradient-to-t from-black/85 via-black/55 to-black/20"></div>
                <div class="{{ $heroInner }} {{ $heroGrid }} pb-12 pt-24 text-white sm:pb-16 sm:pt-32">
                    @include('tenant.site.hero-text')
                    @if ($featured)
                        @include('tenant.partials.featured-campaign', ['campaign' => $featured])
                    @endif
                </div>
            </section>
        @else
            {{-- No photo: the deep green band with the faint star lattice and a gold rule. --}}
            <section class="site-pattern bg-site-deep text-white">
                <div class="{{ $heroInner }} {{ $heroGrid }} pb-14 pt-14 sm:pb-20 sm:pt-20">
                    <div>
                        <span class="mb-6 block h-1.5 w-16 rounded-full bg-gold" aria-hidden="true"></span>
                        @include('tenant.site.hero-text')
                    </div>
                    @if ($featured)
                        @include('tenant.partials.featured-campaign', ['campaign' => $featured])
                    @endif
                </div>
            </section>
        @endif

        @include('tenant.partials.recent-gifts')
    </x-slot:hero>

    <div class="space-y-16 sm:space-y-20">
        @foreach ($sections as $section)
            @include('tenant.site.'.$section)
        @endforeach
    </div>
</x-layouts.public>
