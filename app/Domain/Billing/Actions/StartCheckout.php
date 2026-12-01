<?php

namespace App\Domain\Billing\Actions;

use App\Domain\Billing\Enums\BillingInterval;
use App\Domain\Billing\Plan;
use App\Domain\Billing\StripePrices;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Laravel\Cashier\Checkout;

/**
 * FR-06/07: send the charity to Stripe Checkout for a plan. Days left in the free
 * trial carry over, so subscribing early never costs trial days. The local
 * subscription row is created by the `customer.subscription.created` webhook.
 */
final class StartCheckout
{
    public function __construct(private readonly StripePrices $prices) {}

    public function handle(Tenant $tenant, User $user, Plan $plan, BillingInterval $interval): Checkout
    {
        $builder = $tenant->newSubscription('default', $this->prices->idFor($plan, $interval));

        if ($tenant->onGenericTrial() && $tenant->trial_ends_at !== null) {
            $builder->trialUntil($tenant->trial_ends_at);
        }

        return $builder->checkout([
            'success_url' => route('tenant.billing', ['checkout' => 'success']),
            'cancel_url' => route('tenant.billing'),
            'client_reference_id' => (string) $tenant->id,
        ], [
            'name' => $tenant->name,
            'email' => $user->email,
            'metadata' => ['tenant_id' => $tenant->id, 'subdomain' => $tenant->subdomain],
        ]);
    }
}
