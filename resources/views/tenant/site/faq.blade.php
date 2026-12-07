@php
    // The charity's own questions first, then the standard ones that are true for every charity on Amanah.
    $standard = [
        ['question' => __('Will I get a receipt?'), 'answer' => __('Yes. A receipt arrives by email right after your gift, with a PDF you can keep.')],
        ['question' => __('How do I stop a monthly gift?'), 'answer' => __('Every monthly gift email has a link to stop it. It stops at once and nothing more is charged.')],
        ['question' => __('Is my payment safe?'), 'answer' => __('You pay on Stripe, a secure payment provider. Your card details never reach :charity or :platform.', ['charity' => $tenant->name, 'platform' => config('app.name')])],
        ['question' => __('Can I give without my name being shown?'), 'answer' => __('Yes. Tick “Don’t show my name publicly” when you give. :charity still sees your name for the receipt.', ['charity' => $tenant->name])],
    ];
    $questions = array_merge($site->faq(), $standard);
@endphp
<section id="faq" aria-labelledby="faq-heading" class="scroll-mt-24">
    <h2 id="faq-heading" class="text-2xl font-bold text-foreground sm:text-3xl">{{ __('Questions donors ask') }}</h2>
    <div class="mt-6 divide-y divide-border/70 overflow-hidden rounded-3xl border border-border/60 bg-card shadow-soft">
        @foreach ($questions as $item)
            <details class="group">
                <summary class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-4 px-6 py-4 font-semibold text-foreground transition-colors duration-150 hover:bg-muted/60 [&::-webkit-details-marker]:hidden">
                    <span>{{ $item['question'] }}</span>
                    <x-icon name="chevron-down" class="size-5 text-muted-foreground transition-transform duration-200 group-open:rotate-180 motion-reduce:transition-none" />
                </summary>
                <p class="max-w-prose whitespace-pre-line px-6 pb-5 text-muted-foreground">{{ $item['answer'] }}</p>
            </details>
        @endforeach
    </div>
</section>
