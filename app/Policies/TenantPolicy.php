<?php

namespace App\Policies;

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Models\User;

class TenantPolicy
{
    public function __construct(private readonly TenantManager $tenants) {}

    /**
     * Branding, currency, language (FR-03): Owner and Admin.
     *
     * Role checks run against the bound tenant (spatie team id), so the policy
     * refuses to judge any tenant other than the current one.
     */
    public function updateSettings(User $user, Tenant $tenant): bool
    {
        return $this->tenants->id() === $tenant->id
            && $user->isMemberOf($tenant)
            && $user->hasAnyRole([TenantRole::Owner->value, TenantRole::Admin->value]);
    }
}
