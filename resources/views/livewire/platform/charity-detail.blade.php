@php
    use App\Domain\Tenancy\Enums\TenantStatus;
    use App\Support\Money;
    use Illuminate\Support\Number;

    $tenant = $this->tenant;
    $details = $this->details;
    $locale = app()->getLocale();
    $plan = app(\App\Domain\Tenancy\TenantManager::class)->runAs($tenant, fn () => $tenant->currentPlan());
    $subscription = $details['subscription'];
    $card = 'rounded-3xl border border-border/60 bg-card shadow-soft';
    $row = 'flex justify-between gap-4 py-2 text-sm';
    $canSuspend = in_array($tenant->status, [TenantStatus::Active, TenantStatus::ReadOnly], true);
    $canExtendTrial = \App\Domain\Platform\Actions\ExtendTrial::canExtend($tenant, app(\App\Domain\Tenancy\TenantManager::class));
@endphp

<div class="space-y-6">
    <x-page-header :title="$tenant->name" :breadcrumbs="[route('admin.charities') => __('Charities'), $tenant->name]" class="!mb-0" />

    {{-- Who this charity is, and the way into its dashboard (read-only). --}}
    <section class="flex flex-wrap items-center gap-4 rounded-3xl border border-border/60 bg-card p-5 shadow-soft" aria-label="{{ __('Charity') }}">
        @if ($tenant->logoUrl())
            <img src="{{ $tenant->logoUrl() }}" alt="" width="56" height="56" class="size-14 shrink-0 rounded-xl border border-border bg-white object-contain p-1">
        @else
            <span class="flex size-14 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-xl font-bold text-primary-ink" aria-hidden="true">{{ mb_substr($tenant->name, 0, 1) }}</span>
        @endif
        <div class="min-w-0 flex-1">
            <p class="flex flex-wrap items-center gap-2 text-lg font-semibold text-foreground">
                {{ $tenant->name }}
                <x-badge :color="$tenant->status->color()">{{ $tenant->status->label() }}</x-badge>
                @if ($tenant->isDemo())
                    <x-badge color="primary">{{ __('Demo') }}</x-badge>
                @endif
            </p>
            <a href="{{ $tenant->url() }}" dir="ltr" class="text-sm text-muted-foreground underline-offset-2 hover:underline">{{ $tenant->subdomain }}.{{ config('tenancy.central_domain') }}</a>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ $tenant->url() }}" class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-border bg-card px-4 text-sm font-semibold text-foreground transition-colors duration-150 hover:bg-muted">
                <x-icon name="external" class="size-5 rtl:-scale-x-100" />{{ __('Public site') }}
            </a>
            @if ($tenant->status !== TenantStatus::Suspended)
                <form method="POST" action="{{ route('admin.charities.inspect', $tenant) }}">
                    @csrf
                    <button type="submit" class="inline-flex min-h-11 items-center gap-2 rounded-full bg-primary px-4 text-sm font-semibold text-on-primary transition-colors duration-150 hover:bg-primary-hover">
                        <x-icon name="eye" class="size-5" />{{ __('Open dashboard (read-only)') }}
                    </button>
                </form>
            @endif
        </div>
    </section>

    <div aria-live="polite">
        @if ($status)
            <p class="flex items-center gap-2 rounded-2xl bg-success-bg p-3 text-sm font-medium text-success ring-1 ring-success/20" role="status">
                <x-icon name="check-circle" class="size-5" />{{ $status }}
            </p>
        @endif
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="{{ $card }} p-5" aria-labelledby="about-heading">
                <h2 id="about-heading" class="font-semibold text-foreground">{{ __('Charity') }}</h2>
                <dl class="mt-2 divide-y divide-border">
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Site') }}</dt>
                        <dd><a href="{{ $tenant->url() }}" dir="ltr" class="font-medium text-primary-ink underline underline-offset-2 hover:text-primary-ink-hover">{{ $tenant->subdomain }}.{{ config('tenancy.central_domain') }}</a></dd>
                    </div>
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Owners') }}</dt>
                        <dd class="text-end">
                            @forelse ($details['owners'] as $owner)
                                <p class="font-medium text-foreground">{{ $owner->name }} <span class="font-normal text-muted-foreground" dir="ltr">{{ $owner->email }}</span></p>
                            @empty
                                <span class="text-muted-foreground">—</span>
                            @endforelse
                        </dd>
                    </div>
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Members') }}</dt>
                        <dd class="font-medium text-foreground">{{ Number::format($details['members'], locale: $locale) }}</dd>
                    </div>
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Joined') }}</dt>
                        <dd class="font-medium text-foreground">{{ $tenant->created_at?->translatedFormat('j F Y') }}</dd>
                    </div>
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Setup finished') }}</dt>
                        <dd class="font-medium text-foreground">{{ $tenant->onboarded_at?->translatedFormat('j F Y') ?? __('Not yet') }}</dd>
                    </div>
                </dl>
            </section>

            <section class="{{ $card }} p-5" aria-labelledby="billing-heading">
                <h2 id="billing-heading" class="font-semibold text-foreground">{{ __('Plan and payments') }}</h2>
                <dl class="mt-2 divide-y divide-border">
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Plan') }}</dt>
                        <dd class="font-medium text-foreground">
                            {{ $plan?->name() ?? __('No plan') }}
                            @if ($plan !== null && ! $subscription?->valid())
                                <span class="text-muted-foreground">· {{ __('Trial ends :date', ['date' => $tenant->trial_ends_at?->translatedFormat('j M Y')]) }}</span>
                            @endif
                        </dd>
                    </div>
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Subscription') }}</dt>
                        <dd class="font-medium text-foreground" dir="ltr">{{ $subscription?->stripe_status ?? '—' }}</dd>
                    </div>
                    @if ($tenant->past_due_at)
                        <div class="{{ $row }}">
                            <dt class="text-muted-foreground">{{ __('Missing since') }}</dt>
                            <dd class="font-medium text-warning">{{ $tenant->past_due_at->translatedFormat('j M Y') }}</dd>
                        </div>
                    @endif
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Donations (Stripe)') }}</dt>
                        <dd class="font-medium text-foreground">{{ $tenant->acceptsDonations() ? __('Ready') : ($tenant->stripe_account_id ? __('Setup not finished') : __('Not connected')) }}</dd>
                    </div>
                </dl>
            </section>

            <section class="{{ $card }} p-5" aria-labelledby="numbers-heading">
                <h2 id="numbers-heading" class="font-semibold text-foreground">{{ __('Numbers') }}</h2>
                <dl class="mt-2 divide-y divide-border">
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Campaigns') }}</dt>
                        <dd class="font-medium text-foreground">{{ __(':count (:published published)', ['count' => Number::format($details['campaigns'], locale: $locale), 'published' => Number::format($details['published'], locale: $locale)]) }}</dd>
                    </div>
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Donations') }}</dt>
                        <dd class="font-medium text-foreground">{{ Number::format($details['donations'], locale: $locale) }}</dd>
                    </div>
                    <div class="{{ $row }}">
                        <dt class="text-muted-foreground">{{ __('Raised in total') }}</dt>
                        <dd class="font-medium text-foreground">{{ collect($details['totals'])->map(fn (int $total, string $currency) => Money::format($total, $currency))->implode(' · ') ?: '—' }}</dd>
                    </div>
                </dl>
            </section>

            {{-- FR-23: what the charity's own team changed (read only). --}}
            <x-card :heading="__('Recent charity activity')" :description="__('What the charity\'s team changed, newest first.')" :padded="false">
                @if ($tenant->status !== TenantStatus::Suspended)
                    <x-slot:actions>
                        <form method="POST" action="{{ route('admin.charities.inspect', $tenant) }}">
                            @csrf
                            <input type="hidden" name="to" value="activity">
                            <button type="submit" class="inline-flex min-h-11 items-center text-sm font-medium text-primary-ink hover:text-primary-ink-hover">{{ __('See the full log') }}</button>
                        </form>
                    </x-slot:actions>
                @endif
                @if ($this->activity->isEmpty())
                    <p class="px-5 py-6 text-sm text-muted-foreground">{{ __('The charity\'s team has not changed anything yet.') }}</p>
                @else
                    <x-activity-list :activities="$this->activity" />
                @endif
            </x-card>

            {{-- FR-24: what Super Admins did to this charity. --}}
            <x-card :heading="__('Admin history')" :padded="false">
                <x-slot:actions>
                    <a href="{{ route('admin.activity') }}" class="inline-flex min-h-11 items-center text-sm font-medium text-primary-ink hover:text-primary-ink-hover">{{ __('All admin activity') }}</a>
                </x-slot:actions>
                @if ($this->history->isEmpty())
                    <p class="px-5 py-6 text-sm text-muted-foreground">{{ __('No admin has changed or opened this charity yet.') }}</p>
                @else
                    <x-admin-activity-list :actions="$this->history" />
                @endif
            </x-card>
        </div>

        <div class="space-y-6">
        @if ($canExtendTrial)
            {{-- FR-24: more free-trial days (no Stripe). --}}
            <section class="{{ $card }} p-5" aria-labelledby="trial-heading">
                <h2 id="trial-heading" class="font-semibold text-foreground">{{ __('Free trial') }}</h2>
                <p class="mt-2 text-sm text-foreground">
                    @if ($tenant->trial_ends_at?->isFuture())
                        {{ __('Ends on :date (:left).', ['date' => $tenant->trial_ends_at->translatedFormat('j F Y'), 'left' => $tenant->trial_ends_at->diffForHumans()]) }}
                    @elseif ($tenant->trial_ends_at)
                        {{ __('Ended on :date.', ['date' => $tenant->trial_ends_at->translatedFormat('j F Y')]) }}
                    @else
                        {{ __('No trial yet.') }}
                    @endif
                </p>
                <p class="mt-1 text-sm text-muted-foreground">{{ __('Give more days, for example while the charity sets up its payments. A read-only charity opens again.') }}</p>
                <div class="mt-4 grid grid-cols-2 gap-2">
                    @foreach (\App\Domain\Platform\Actions\ExtendTrial::DAYS as $days)
                        <button type="button" wire:click="extendTrial({{ $days }})" wire:loading.attr="disabled"
                            wire:confirm="{{ __('Add :days days to the free trial of :charity?', ['days' => $days, 'charity' => $tenant->name]) }}"
                            class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border border-border bg-card px-3 text-sm font-semibold text-foreground transition-colors duration-150 hover:bg-muted disabled:opacity-60">
                            <x-icon name="plus" class="size-4" />{{ trans_choice(':count day|:count days', $days) }}
                        </button>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="{{ $card }} h-fit p-5" aria-labelledby="access-heading">
            <h2 id="access-heading" class="font-semibold text-foreground">{{ __('Access') }}</h2>

            @if ($tenant->status === TenantStatus::Suspended)
                <p class="mt-2 text-sm text-foreground">{{ __('Suspended on :date.', ['date' => $tenant->suspended_at?->translatedFormat('j F Y, H:i')]) }}</p>
                <p class="mt-2 rounded-xl bg-muted p-3 text-sm text-foreground">{{ $tenant->suspension_reason }}</p>
                <x-button type="button" class="mt-4 w-full" wire:click="reactivate" loading
                    wire:confirm="{{ __('Reactivate :charity? Its site and dashboard open again.', ['charity' => $tenant->name]) }}">
                    <x-icon name="arrow-path" class="size-5" />{{ __('Reactivate charity') }}
                </x-button>
            @elseif ($canSuspend)
                <p class="mt-2 text-sm text-muted-foreground">{{ __('Suspending closes the charity’s site, donation pages and dashboard at once. Nothing is deleted, and the Owners get an email with your reason.') }}</p>
                <form wire:submit="suspend" class="mt-4 space-y-3">
                    <x-form.textarea id="reason" wire:model="reason" :label="__('Reason (sent to the Owners)')" rows="4" required maxlength="{{ \App\Livewire\Platform\CharityDetail::REASON_MAX }}" />
                    <button type="submit" wire:loading.attr="disabled"
                        wire:confirm="{{ __('Suspend :charity now?', ['charity' => $tenant->name]) }}"
                        class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-destructive px-4 py-2 text-sm font-semibold text-white transition-colors duration-150 hover:bg-destructive/90 disabled:opacity-60">
                        <x-icon name="warning" class="size-5" />{{ __('Suspend charity') }}
                    </button>
                </form>
            @else
                <p class="mt-2 text-sm text-muted-foreground">{{ __('This charity has not verified its email yet, so there is nothing to suspend.') }}</p>
                <p class="mt-2 text-sm text-foreground">{{ __('Registered :when. The site and dashboard open once an Owner clicks the link in the email.', ['when' => $tenant->created_at?->diffForHumans()]) }}</p>
                <x-button type="button" variant="secondary" class="mt-4 w-full" wire:click="resendVerification" loading>
                    <x-icon name="mail" class="size-5" />{{ __('Resend verification email') }}
                </x-button>
            @endif
        </section>
        </div>
    </div>
</div>
