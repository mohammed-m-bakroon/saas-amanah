<?php

namespace App\Domain\Billing\Enums;

/**
 * FR-10: why a charity is read-only.
 */
enum ReadOnlyReason: string
{
    /** The subscription payment is still missing after the grace period. */
    case Payment = 'payment';

    /** No plan: the free trial ended (or the subscription ended) and nothing was bought. */
    case NoPlan = 'no_plan';

    public function explanation(): string
    {
        return match ($this) {
            self::Payment => __('The payment for your plan is still missing after :days days.', ['days' => (int) config('billing.grace_days')]),
            self::NoPlan => __('Your charity has no plan: the free trial or the subscription has ended.'),
        };
    }
}
