<?php

namespace App\Domain\Fundraising\Exceptions;

use App\Domain\Fundraising\Enums\FundraiserStatus;
use DomainException;

/**
 * The page cannot move to that status (e.g. a closed page cannot go live again). Translated, safe to show.
 */
final class InvalidFundraiserTransition extends DomainException
{
    public static function between(FundraiserStatus $from, FundraiserStatus $to): self
    {
        return new self(__('A page that is “:from” cannot become “:to”.', ['from' => $from->label(), 'to' => $to->label()]));
    }
}
