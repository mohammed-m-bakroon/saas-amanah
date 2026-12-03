<?php

namespace App\Domain\Tenancy\Enums;

enum TenantStatus: string
{
    /** Registered, email not verified yet (FR-02). */
    case Pending = 'pending';

    case Active = 'active';

    /** Payment failed past the grace period: data kept, writes blocked (FR-10). */
    case ReadOnly = 'read_only';

    /** Suspended by the Super Admin. */
    case Suspended = 'suspended';

    public function canBeVisited(): bool
    {
        return $this !== self::Suspended;
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Not verified'),
            self::Active => __('Active'),
            self::ReadOnly => __('Read-only'),
            self::Suspended => __('Suspended'),
        };
    }

    /**
     * `<x-badge color>` for this status.
     */
    public function color(): string
    {
        return match ($this) {
            self::Pending => 'gray',
            self::Active => 'success',
            self::ReadOnly => 'warning',
            self::Suspended => 'danger',
        };
    }
}
