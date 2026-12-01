<?php

namespace App\Domain\Billing\Enums;

enum BillingInterval: string
{
    case Monthly = 'monthly';

    case Yearly = 'yearly';

    public function label(): string
    {
        return match ($this) {
            self::Monthly => __('Monthly'),
            self::Yearly => __('Yearly'),
        };
    }

    /**
     * Stripe's recurring.interval value.
     */
    public function stripeInterval(): string
    {
        return match ($this) {
            self::Monthly => 'month',
            self::Yearly => 'year',
        };
    }
}
