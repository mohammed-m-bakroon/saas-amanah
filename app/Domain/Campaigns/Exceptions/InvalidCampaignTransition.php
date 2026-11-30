<?php

namespace App\Domain\Campaigns\Exceptions;

use App\Domain\Campaigns\Enums\CampaignStatus;
use DomainException;

/**
 * A status change FR-12 does not allow. The message is translated and safe to show.
 */
class InvalidCampaignTransition extends DomainException
{
    public static function between(CampaignStatus $from, CampaignStatus $to): self
    {
        return new self(__('A :from campaign cannot be changed to :to.', [
            'from' => mb_strtolower($from->label()),
            'to' => mb_strtolower($to->label()),
        ]));
    }

    public static function ended(): self
    {
        return new self(__('This campaign\'s end date has passed. Change the end date before publishing.'));
    }
}
