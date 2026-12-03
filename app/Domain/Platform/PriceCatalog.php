<?php

namespace App\Domain\Platform;

use App\Domain\Billing\Plan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Cashier;
use Stripe\Exception\ExceptionInterface as StripeException;

/**
 * FR-24: what a subscription price is worth per month, for MRR. Read from Stripe because a
 * charity keeps the price it subscribed at, even after `billing:sync-plans` changed the plan's
 * amount. A Stripe price's amount and interval can never change, so it is cached for good.
 */
class PriceCatalog
{
    /**
     * @return array{amount: float, estimated: bool} monthly amount in minor units; estimated = Stripe
     *                                               could not be asked, so the plan's current monthly amount was used
     */
    public function monthlyAmount(string $priceId, ?string $productId): array
    {
        $price = Cache::get($this->key($priceId));

        if (! is_array($price)) {
            try {
                $stripePrice = Cashier::stripe()->prices->retrieve($priceId);
                $price = [
                    'amount' => (int) $stripePrice->unit_amount,
                    'interval' => (string) ($stripePrice->recurring->interval ?? 'month'),
                    'count' => max(1, (int) ($stripePrice->recurring->interval_count ?? 1)),
                ];
                Cache::forever($this->key($priceId), $price);
            } catch (StripeException $exception) {
                // An API error, or Stripe not configured (no key): fall back to the plan price.
                Log::warning('Could not read a Stripe price for MRR.', ['price' => $priceId, 'error' => $exception->getMessage()]);

                return ['amount' => (float) (Plan::forProduct($productId)->monthlyAmount ?? 0), 'estimated' => true];
            }
        }

        $months = match ($price['interval']) {
            'year' => 12,
            'week' => 12 / 52,
            'day' => 12 / 365,
            default => 1,
        } * $price['count'];

        return ['amount' => $price['amount'] / $months, 'estimated' => false];
    }

    private function key(string $priceId): string
    {
        return "platform.price.$priceId";
    }
}
