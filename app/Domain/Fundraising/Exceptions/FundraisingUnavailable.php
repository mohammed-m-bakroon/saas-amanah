<?php

namespace App\Domain\Fundraising\Exceptions;

use DomainException;

/**
 * A supporter cannot start a fundraising page here right now. The message is translated and safe to show.
 */
final class FundraisingUnavailable extends DomainException
{
    public static function forCampaign(): self
    {
        return new self(__('This campaign is not taking new fundraising pages.'));
    }

    public static function forCharity(): self
    {
        return new self(__('This charity is not taking new fundraising pages right now.'));
    }
}
