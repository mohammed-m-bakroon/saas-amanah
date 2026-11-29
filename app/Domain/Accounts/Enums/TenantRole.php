<?php

namespace App\Domain\Accounts\Enums;

/**
 * A user's role inside one charity (spatie role name, scoped by tenant_id).
 */
enum TenantRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Accountant = 'accountant';

    public function label(): string
    {
        return match ($this) {
            self::Owner => __('Owner'),
            self::Admin => __('Admin'),
            self::Accountant => __('Accountant'),
        };
    }
}
