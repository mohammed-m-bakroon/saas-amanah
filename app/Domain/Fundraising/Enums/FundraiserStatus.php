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
     * What the charity may do next. Approve (pending → live), hide (pending/live → hidden), show again
     * (hidden → live), close (live/hidden → closed). Closed is final.
     */
    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Pending => [self::Live, self::Hidden],
            self::Live => [self::Hidden, self::Closed],
            self::Hidden => [self::Live, self::Closed],
            self::Closed => [],
        }, true);
    }

    /**
     * Badge color in the dashboard (<x-badge color>).
     */
    public function color(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Live => 'success',
            self::Hidden => 'danger',
            self::Closed => 'gray',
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
