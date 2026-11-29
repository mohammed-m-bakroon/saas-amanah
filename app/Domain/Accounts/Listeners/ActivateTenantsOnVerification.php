<?php

namespace App\Domain\Accounts\Listeners;

use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Events\Verified;

/**
 * FR-02: verifying the owner's email activates their pending charity.
 *
 * A tenant is `pending` only between registration and that verification, and
 * its only member at that point is the owner (invitations need an active tenant).
 */
final class ActivateTenantsOnVerification
{
    public function handle(Verified $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $event->user->tenants()
            ->where('tenants.status', TenantStatus::Pending->value)
            ->get()
            ->each(fn (Tenant $tenant) => $tenant->update(['status' => TenantStatus::Active]));
    }
}
