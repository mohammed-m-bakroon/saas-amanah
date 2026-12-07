@php
    $vars = ['charity' => $tenant->name, 'platform' => config('app.name')];
    $contact = $contactEmail
        ? __('Write to :charity at :email.', ['charity' => $tenant->name, 'email' => $contactEmail])
        : __('Use the contact details on the :charity home page.', ['charity' => $tenant->name]);

    // Plain-language sections; each is a heading and one or more paragraphs. They describe how this site really works.
    $sections = $page === 'privacy' ? [
        [__('Who runs this site'), [
            __(':charity runs this site and the donations made on it. The site runs on :platform, a service for charities.', $vars),
        ]],
        [__('What we keep when you give'), [
            __('Your name, email address, the amount, the campaign, the date, your language, and whether you asked us not to show your name.'),
            __('Card details go straight to Stripe, our payment provider. They never reach :charity or :platform.', $vars),
        ]],
        [__('Why we keep it'), [
            __('To take your donation, send your receipt, let you stop a monthly gift, keep the records the law asks of us, and show your name among recent donors, unless you chose not to show it.'),
        ]],
        [__('Who can see it'), [
            __('The :charity team, Stripe to process the payment, and :platform to run the service. Your data is never sold or used for advertising.', $vars),
        ]],
        [__('How long we keep it'), [
            __('As long as needed for the donation records that accounting rules and the law require.'),
        ]],
        [__('Your choices'), [
            __('You can give without your name being shown, stop a monthly gift at any time from its email, and ask to see, correct or delete your details.'),
            $contact,
        ]],
        [__('Cookies'), [
            __('This site only uses the cookies it needs to work, such as your language choice and security protection. There are no advertising or tracking cookies.'),
        ]],
    ] : [
        [__('About these terms'), [
            __('These terms cover this site and the donations you make to :charity on it.', $vars),
        ]],
        [__('Your donation'), [
            __('Your payment goes to :charity’s own payment account at Stripe. You choose the amount and whether you give once or every month.', $vars),
        ]],
        [__('Monthly gifts'), [
            __('A monthly gift is charged on the same day each month until you stop it. Every monthly gift email has a link to stop it at once.'),
        ]],
        [__('Receipts'), [
            __('You get a receipt by email for every payment. Whether it can be used for tax depends on the law where you live.'),
        ]],
        [__('Refunds and questions'), [
            __('If you made a mistake or have a question about how a gift was used, contact :charity. Refunds are decided by :charity.', $vars),
            $contact,
        ]],
        [__('Changes'), [
            __('These terms may change. The date at the top shows when they last did.'),
        ]],
    ];
    $title = $page === 'privacy' ? __('Privacy policy') : __('Terms of giving');
@endphp
<x-layouts.public :title="$title">
    <article aria-labelledby="legal-title" class="mx-auto max-w-3xl rounded-3xl border border-border/60 bg-card p-6 shadow-soft sm:p-10">
        <h1 id="legal-title" class="text-3xl font-bold tracking-tight text-foreground sm:text-4xl">{{ $title }}</h1>
        <p class="mt-2 text-muted-foreground">
            {{ __('Last updated :date', ['date' => $lastUpdated->translatedFormat('j F Y')]) }}
        </p>

        <div class="mt-8 space-y-8">
            @foreach ($sections as [$heading, $paragraphs])
                <section>
                    <h2 class="text-lg font-bold text-foreground">{{ $heading }}</h2>
                    @foreach ($paragraphs as $paragraph)
                        <p class="mt-2 max-w-prose leading-7 text-foreground/90">{{ $paragraph }}</p>
                    @endforeach
                </section>
            @endforeach
        </div>

        <p class="mt-10 border-t border-border/60 pt-6 text-sm text-muted-foreground">
            <a href="{{ $page === 'privacy' ? route('tenant.terms') : route('tenant.privacy') }}" class="font-semibold text-foreground underline underline-offset-4">
                {{ $page === 'privacy' ? __('Terms of giving') : __('Privacy policy') }}
            </a>
        </p>
    </article>
</x-layouts.public>
