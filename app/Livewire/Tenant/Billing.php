<?php

namespace App\Livewire\Tenant;

use App\Domain\Billing\Actions\StartCheckout;
use App\Domain\Billing\Enums\BillingInterval;
use App\Domain\Billing\Exceptions\PlanNotAvailable;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Plan;
use App\Domain\Billing\PlanLimits;
use App\Domain\Tenancy\Attributes\AllowedWhenReadOnly;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Stripe\Exception\ApiErrorException;

/**
 * FR-06 → FR-08: the charity's plan. Stays usable while the charity is read-only (FR-10),
 * so it can pay. Choosing a plan goes to Stripe Checkout;
 * changing plan, the card, invoices and cancelling happen in the Stripe Customer Portal.
 *
 * @property-read Tenant $tenant
 * @property-read Subscription|null $activeSubscription
 */
#[AllowedWhenReadOnly(storesNothing: false)]
#[Layout('components.layouts.dashboard')]
class Billing extends Component
{
    public string $interval = 'monthly';

    public bool $justSubscribed = false;

    public ?string $error = null;

    public function mount(): void
    {
        $this->authorize('manageBilling', $this->tenant);

        // Back from Checkout: the webhook may not have arrived yet, so say so instead of "no plan".
        $this->justSubscribed = request()->query('checkout') === 'success';
    }

    #[Computed]
    public function tenant(): Tenant
    {
        return app(TenantManager::class)->current() ?? abort(404);
    }

    /**
     * The subscription that still gives a plan (active, on trial, cancelled but not ended, past due).
     */
    #[Computed]
    public function activeSubscription(): ?Subscription
    {
        $subscription = $this->tenant->subscription();

        return $subscription instanceof Subscription && $subscription->valid() ? $subscription : null;
    }

    public function choosePlan(string $plan, StartCheckout $startCheckout): void
    {
        $tenant = $this->tenant;
        $this->authorize('manageBilling', $tenant);
        $this->reset('error');

        // Already subscribed: plan changes go through the portal (proration, card, confirmation).
        if ($this->activeSubscription !== null) {
            $this->manage();

            return;
        }

        $chosen = Plan::find($plan);
        $interval = BillingInterval::tryFrom($this->interval);
        $user = auth()->user();

        if ($chosen === null || $interval === null || ! $user instanceof User) {
            $this->error = __('Please choose one of the plans below.');

            return;
        }

        try {
            // Paid, but the webhook has not arrived yet (or was lost): never start a second subscription.
            if ($this->hasSubscriptionInStripe($tenant)) {
                $this->manage();

                return;
            }

            $checkout = $startCheckout->handle($tenant, $user, $chosen, $interval);
        } catch (PlanNotAvailable|ApiErrorException $e) {
            report($e);
            $this->error = __('Payments are not available right now. Please try again in a few minutes.');

            return;
        }

        $this->redirect((string) $checkout->asStripeCheckoutSession()->url);
    }

    public function manage(): void
    {
        $tenant = $this->tenant;
        $this->authorize('manageBilling', $tenant);
        $this->reset('error');

        if (! $tenant->hasStripeId()) {
            $this->error = __('Choose a plan first.');

            return;
        }

        try {
            $url = $tenant->billingPortalUrl(route('tenant.billing'));
        } catch (ApiErrorException $e) {
            report($e);
            $this->error = __('Payments are not available right now. Please try again in a few minutes.');

            return;
        }

        $this->redirect($url);
    }

    /**
     * Ask Stripe itself, not only the local table that webhooks fill.
     */
    private function hasSubscriptionInStripe(Tenant $tenant): bool
    {
        if (! $tenant->hasStripeId()) {
            return false;
        }

        $subscriptions = $tenant->stripe()->subscriptions->all(['customer' => $tenant->stripe_id, 'status' => 'all', 'limit' => 10]);

        foreach ($subscriptions->data as $subscription) {
            if (in_array($subscription->status, ['active', 'trialing', 'past_due', 'unpaid'], true)) {
                return true;
            }
        }

        return false;
    }

    public function render(): View
    {
        $interval = BillingInterval::tryFrom($this->interval) ?? BillingInterval::Monthly;
        $plans = Plan::all();
        $limits = app(PlanLimits::class);
        $first = $plans[0] ?? null;

        return view('livewire.tenant.billing', [
            'plans' => $plans,
            'currentPlan' => $this->tenant->currentPlan(),
            'selectedInterval' => $interval,
            'monthsFree' => $first !== null && $first->monthlyAmount > 0
                ? max(0, 12 - intdiv($first->yearlyAmount, $first->monthlyAmount))
                : 0,
            'summary' => $this->summary(),
            'usage' => [
                ['label' => __('Published campaigns'), 'icon' => 'megaphone', ...$limits->campaignUsage($this->tenant)],
                ['label' => __('Team members'), 'icon' => 'users', 'hint' => __('Including pending invitations'), ...$limits->teamUsage($this->tenant)],
            ],
        ])->title(__('Billing'));
    }

    /**
     * One sentence about where the charity stands, with a tone for the card.
     *
     * @return array{tone: 'success'|'warning'|'danger'|'primary', icon: string, title: string, body: string}
     */
    private function summary(): array
    {
        $tenant = $this->tenant;
        $subscription = $this->activeSubscription;
        $plan = $tenant->currentPlan();
        $planName = $plan?->name() ?? __('paid');

        if ($subscription !== null) {
            if ($subscription->pastDue()) {
                return ['tone' => 'danger', 'icon' => 'warning', 'title' => __('Your last payment failed'),
                    'body' => __('Update your card in “Manage subscription” to keep your :plan plan.', ['plan' => $planName])];
            }

            if ($subscription->onGracePeriod()) {
                return ['tone' => 'warning', 'icon' => 'clock', 'title' => __('Your :plan plan is cancelled', ['plan' => $planName]),
                    'body' => __('It stays active until :date. You can resume it in “Manage subscription”.', ['date' => $subscription->ends_at?->translatedFormat('j M Y')])];
            }

            if ($subscription->onTrial()) {
                return ['tone' => 'primary', 'icon' => 'clock', 'title' => __('You are on the :plan plan', ['plan' => $planName]),
                    'body' => __('Your free trial ends on :date. Your card is charged after that.', ['date' => $subscription->trial_ends_at?->translatedFormat('j M Y')])];
            }

            return ['tone' => 'success', 'icon' => 'check-circle', 'title' => __('You are on the :plan plan', ['plan' => $planName]),
                'body' => __('Change plan, update your card or download invoices in “Manage subscription”.')];
        }

        if ($tenant->onGenericTrial() && $tenant->trial_ends_at !== null) {
            $days = max(1, (int) ceil(now()->diffInDays($tenant->trial_ends_at)));

            return ['tone' => 'primary', 'icon' => 'clock', 'title' => trans_choice('Free trial: :count day left|Free trial: :count days left', $days),
                'body' => __('Your trial ends on :date. Choose a plan now and you keep the remaining trial days.', ['date' => $tenant->trial_ends_at->translatedFormat('j M Y')])];
        }

        if ($tenant->hasExpiredGenericTrial()) {
            return ['tone' => 'warning', 'icon' => 'warning', 'title' => __('Your free trial has ended'),
                'body' => __('Choose a plan to keep running your campaigns.')];
        }

        return ['tone' => 'warning', 'icon' => 'info', 'title' => __('You do not have a plan yet'),
            'body' => __('Choose a plan to keep running your campaigns.')];
    }
}
