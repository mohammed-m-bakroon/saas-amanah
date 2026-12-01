<?php

namespace App\Console\Commands;

use App\Domain\Billing\Enums\BillingInterval;
use App\Domain\Billing\Plan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Cashier;
use Stripe\Exception\InvalidRequestException;
use Stripe\Price;

/**
 * Makes Stripe match config/billing.php: one product per plan (fixed id) and one
 * active price per interval (lookup key). Safe to run again: unchanged prices are
 * kept; a changed amount gets a new price and the old one is archived (Stripe prices
 * are immutable, and existing subscribers keep their old price until they change plan).
 */
class SyncBillingPlans extends Command
{
    protected $signature = 'billing:sync-plans';

    protected $description = 'Create or update the subscription plans and prices in Stripe';

    public function handle(): int
    {
        $stripe = Cashier::stripe();
        $currency = Plan::currency();

        foreach (Plan::all() as $plan) {
            $name = 'Amanah '.ucfirst($plan->key);

            try {
                $stripe->products->retrieve($plan->productId());
                $stripe->products->update($plan->productId(), ['name' => $name, 'active' => true]);
            } catch (InvalidRequestException) {
                $stripe->products->create(['id' => $plan->productId(), 'name' => $name]);
                $this->line("Created product {$plan->productId()}");
            }

            foreach (BillingInterval::cases() as $interval) {
                $lookupKey = $plan->lookupKey($interval);
                $amount = $plan->amount($interval);

                /** @var Price|null $current */
                $current = $stripe->prices->all(['lookup_keys' => [$lookupKey], 'active' => true, 'limit' => 1])->data[0] ?? null;

                if ($current !== null && $current->unit_amount === $amount && $current->currency === $currency
                    && $current->recurring?->interval === $interval->stripeInterval()) {
                    $this->line("Unchanged $lookupKey");

                    continue;
                }

                $stripe->prices->create([
                    'product' => $plan->productId(),
                    'unit_amount' => $amount,
                    'currency' => $currency,
                    'recurring' => ['interval' => $interval->stripeInterval()],
                    'lookup_key' => $lookupKey,
                    'transfer_lookup_key' => true,
                ]);

                if ($current !== null) {
                    $stripe->prices->update($current->id, ['active' => false]);
                }

                Cache::forget("billing.price.$lookupKey");
                $this->info("Saved $lookupKey: $amount $currency");
            }
        }

        $this->info('Stripe plans are in sync.');

        return self::SUCCESS;
    }
}
