<?php

namespace App\Policies;

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Platform\Inspection;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Models\User;

/**
 * Who may change a charity and its team.
 *
 * Role checks run against the bound tenant (spatie team id), so every ability
 * refuses to judge any tenant other than the current one.
 */
class TenantPolicy
{
    public function __construct(
        private readonly TenantManager $tenants,
        private readonly Inspection $inspection,
    ) {}

    /**
     * FR-24: a Super Admin viewing this charity may open every page. Nothing can be saved:
     * ReadOnlyGuard refuses the actions.
     */
    public function before(User $user, string $ability): ?bool
    {
        return $this->inspection->active($user) ? true : null;
    }

    /**
     * Branding, currency, language (FR-03): Owner and Admin.
     */
    public function updateSettings(User $user, Tenant $tenant): bool
    {
        return $this->isManager($user, $tenant);
    }

    /**
     * Team page, invitations (FR-04): Owner and Admin.
     */
    public function manageTeam(User $user, Tenant $tenant): bool
    {
        return $this->isManager($user, $tenant);
    }

    /**
     * Campaign list (FR-11): every member, so Accountants can follow campaigns.
     */
    public function viewCampaigns(User $user, Tenant $tenant): bool
    {
        return $this->tenants->id() === $tenant->id && $user->isMemberOf($tenant);
    }

    /**
     * Donors list and donations export (FR-20, FR-21): every member; Accountants need them most.
     */
    public function viewDonors(User $user, Tenant $tenant): bool
    {
        return $this->tenants->id() === $tenant->id && $user->isMemberOf($tenant);
    }

    /**
     * Activity log (FR-23): Owner and Admin, the people who run the charity's account.
     */
    public function viewActivity(User $user, Tenant $tenant): bool
    {
        return $this->isManager($user, $tenant);
    }

    /**
     * Create, edit, publish, complete, archive campaigns (FR-11, FR-12): Owner and Admin.
     */
    public function manageCampaigns(User $user, Tenant $tenant): bool
    {
        return $this->isManager($user, $tenant);
    }

    /**
     * Plan, payment method, invoices, cancelling (FR-06 → FR-08): Owners only, because
     * it spends the charity's money.
     */
    public function manageBilling(User $user, Tenant $tenant): bool
    {
        return $this->tenants->id() === $tenant->id
            && $user->isMemberOf($tenant)
            && $user->hasRole(TenantRole::Owner->value);
    }

    /**
     * Connect the charity's payment account, where donations are paid (FR-19): Owners only, because
     * it gives Stripe the charity's bank account and identity.
     */
    public function managePayments(User $user, Tenant $tenant): bool
    {
        return $this->manageBilling($user, $tenant);
    }

    /**
     * Owners may invite any role; Admins may not create Owners.
     */
    public function inviteAs(User $user, Tenant $tenant, TenantRole $role): bool
    {
        if (! $this->isManager($user, $tenant)) {
            return false;
        }

        return $role !== TenantRole::Owner || $user->hasRole(TenantRole::Owner->value);
    }

    /**
     * Never yourself, never the last Owner, and only Owners remove Owners.
     */
    public function removeMember(User $user, Tenant $tenant, User $member): bool
    {
        if (! $this->isManager($user, $tenant) || $user->is($member) || ! $member->isMemberOf($tenant)) {
            return false;
        }

        if (! $member->hasRole(TenantRole::Owner->value)) {
            return true;
        }

        return $user->hasRole(TenantRole::Owner->value)
            && $tenant->users()->role(TenantRole::Owner->value)->count() > 1;
    }

    private function isManager(User $user, Tenant $tenant): bool
    {
        return $this->tenants->id() === $tenant->id
            && $user->isMemberOf($tenant)
            && $user->hasAnyRole([TenantRole::Owner->value, TenantRole::Admin->value]);
    }
}
