<?php

namespace App\Domain\Fundraising\Enums;

/**
 * Where a supporter's fundraising page stands.
 *
 * - Pending: waiting for the charity's approval (the campaign asks for it); only its owner sees it.
 * - Live: public and taking gifts while the campaign is open.
 * - Hidden: taken down by the charity; only its owner sees it.
 * - Closed: finished; still public so supporters can see what was raised, but no new gifts.
 */
enum FundraiserStatus: string
{
    case Pending = 'pending';
    case Live = 'live';
    case Hidden = 'hidden';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Waiting for approval'),
            self::Live => __('Live'),
            self::Hidden => __('Hidden'),
            self::Closed => __('Closed'),
        };
    }

    /**
     * Anyone may open the page (not only its owner).
     */
    public function isPublic(): bool
    {
        return in_array($this, [self::Live, self::Closed], true);
    }
}
