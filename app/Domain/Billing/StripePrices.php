<?php

namespace App\Domain\Billing;

use App\Domain\Billing\Enums\BillingInterval;
use App\Domain\Billing\Exceptions\PlanNotAvailable;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Cashier;

/**
 * Finds the Stripe price of a plan by its lookup key, so no price id lives in .env.
 * Prices are created by `billing:sync-plans`.
 */
class StripePrices
{
    public function idFor(Plan $plan, BillingInterval $interval): string
    {
        $lookupKey = $plan->lookupKey($interval);

        return Cache::remember("billing.price.$lookupKey", now()->addHour(), function () use ($lookupKey): string {
            $prices = Cashier::stripe()->prices->all(['lookup_keys' => [$lookupKey], 'active' => true, 'limit' => 1]);

            return $prices->data[0]->id ?? throw PlanNotAvailable::missingPrice($lookupKey);
        });
    }
}
