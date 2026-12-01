<?php

namespace App\Domain\Billing\Exceptions;

use RuntimeException;

/**
 * Stripe has no active price for a plan: `billing:sync-plans` was not run.
 */
final class PlanNotAvailable extends RuntimeException
{
    public static function missingPrice(string $lookupKey): self
    {
        return new self("No active Stripe price with lookup key [$lookupKey]. Run `php artisan billing:sync-plans`.");
    }
}
