<?php

namespace App\Domain\Billing\Exceptions;

use App\Domain\Billing\Plan;
use App\Domain\Billing\PlanLimits;
use DomainException;

/**
 * FR-09: the charity's plan does not allow this. The message is translated and safe to show.
 */
final class PlanLimitReached extends DomainException
{
    public static function campaigns(?Plan $plan): self
    {
        if ($plan === null) {
            return new self(__('Choose a plan to publish campaigns.'));
        }

        return new self(trans_choice(
            'Your :plan plan allows :count published campaign. Complete or archive one, or upgrade your plan.|Your :plan plan allows :count published campaigns. Complete or archive one, or upgrade your plan.',
            (int) $plan->limit(PlanLimits::CAMPAIGNS),
            ['plan' => $plan->name()],
        ));
    }

    /**
     * Shown to the supporter, not to the charity: no plan names, no upgrade advice.
     */
    public static function fundraising(): self
    {
        return new self(__('This charity is not taking new fundraising pages right now.'));
    }

    public static function teamMembers(?Plan $plan, int $seatsLeft): self
    {
        if ($plan === null) {
            return new self(__('Choose a plan to invite team members.'));
        }

        $limit = __('Your :plan plan allows :count team members, including pending invitations.', [
            'plan' => $plan->name(),
            'count' => (int) $plan->limit(PlanLimits::TEAM_MEMBERS),
        ]);

        return new self($limit.' '.($seatsLeft > 0
            ? trans_choice('You can invite :count more person.|You can invite :count more people.', $seatsLeft)
            : __('Remove a member or cancel an invitation, or upgrade your plan.')));
    }
}
