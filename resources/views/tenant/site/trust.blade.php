@php
    use App\Support\Money;
    use Illuminate\Support\Number;

    $locale = app()->getLocale();
    $registration = $site->registrationNumber();
    $tint = 'bg-[color-mix(in_oklab,var(--brand-primary)_10%,var(--color-card))]';
    $steps = [
        ['title' => __('Choose a campaign'), 'text' => __('Read what each campaign is for and how close it is to its goal.')],
        ['title' => __('Give securely'), 'text' => __('Pay by card on Stripe, once or every month. Your card details never reach :charity.', ['charity' => $tenant->name])],
        ['title' => __('Get your receipt'), 'text' => __('A receipt arrives by email right away. A monthly gift can be stopped any time from its email.')],
    ];
@endphp
{{--
    Trust section: real all-time totals (only once there are gifts), how giving works in three steps, and
    the trust signs. Every number comes from recorded donations; nothing here is typed by the charity
    except the optional registration number.
--}}
<section id="trust" aria-labelledby="trust-heading" class="scroll-mt-24">
    <h2 id="trust-heading" class="text-2xl font-bold text-foreground sm:text-3xl">{{ __('Giving to :charity', ['charity' => $tenant->name]) }}</h2>

    @if ($totals['gifts'] > 0)
        <dl class="mt-6 grid gap-6 rounded-3xl {{ $tint }} p-6 sm:grid-cols-3 sm:p-8">
            <div>
                <dt class="text-muted-foreground">{{ __('Raised so far') }}</dt>
                <dd class="mt-1 text-3xl font-bold tracking-tight text-foreground sm:text-4xl">{{ Money::format($totals['amount'], $totals['currency']) }}</dd>
            </div>
            <div>
                <dt class="text-muted-foreground">{{ __('Donors') }}</dt>
                <dd class="mt-1 text-3xl font-bold tracking-tight text-foreground sm:text-4xl">{{ Number::format($totals['donors'], locale: $locale) }}</dd>
            </div>
            <div>
                @if ($completedCount > 0)
                    <dt class="text-muted-foreground">{{ __('Campaigns completed') }}</dt>
                    <dd class="mt-1 text-3xl font-bold tracking-tight text-foreground sm:text-4xl">{{ Number::format($completedCount, locale: $locale) }}</dd>
                @else
                    <dt class="text-muted-foreground">{{ __('Gifts received') }}</dt>
                    <dd class="mt-1 text-3xl font-bold tracking-tight text-foreground sm:text-4xl">{{ Number::format($totals['gifts'], locale: $locale) }}</dd>
                @endif
            </div>
        </dl>
    @endif

    <h3 class="mt-10 text-lg font-bold text-foreground">{{ __('How your donation works') }}</h3>
    <ol class="mt-4 grid gap-4 sm:grid-cols-3">
        @foreach ($steps as $index => $step)
            <li class="rounded-3xl border border-border/60 bg-card p-6 shadow-soft">
                <span class="flex size-10 items-center justify-center rounded-full {{ $tint }} text-lg font-bold text-foreground" aria-hidden="true">{{ Number::format($index + 1, locale: $locale) }}</span>
                <p class="mt-4 font-bold text-foreground">{{ $step['title'] }}</p>
                <p class="mt-1 text-muted-foreground">{{ $step['text'] }}</p>
            </li>
        @endforeach
    </ol>

    <ul class="mt-6 flex flex-wrap gap-3" aria-label="{{ __('Why you can give with confidence') }}">
        @if ($registration)
            <li class="inline-flex min-h-11 items-center gap-2 rounded-full bg-card px-4 text-sm font-semibold text-foreground shadow-sm">
                <x-icon name="check-badge" class="size-5 text-success" />{{ __('Registered charity: :number', ['number' => $registration]) }}
            </li>
        @endif
        <li class="inline-flex min-h-11 items-center gap-2 rounded-full bg-card px-4 text-sm font-semibold text-foreground shadow-sm">
            <x-icon name="lock" class="size-5 text-success" />{{ __('Secure payments by Stripe') }}
        </li>
        <li class="inline-flex min-h-11 items-center gap-2 rounded-full bg-card px-4 text-sm font-semibold text-foreground shadow-sm">
            <x-icon name="envelope-open" class="size-5 text-success" />{{ __('Receipt by email for every gift') }}
        </li>
        <li class="inline-flex min-h-11 items-center gap-2 rounded-full bg-card px-4 text-sm font-semibold text-foreground shadow-sm">
            <x-icon name="eye" class="size-5 text-success" />{{ __('You can give without showing your name') }}
        </li>
    </ul>
</section>
