<?php

namespace App\Domain\Accounts\Actions;

use App\Domain\Accounts\Models\Invitation;
use App\Domain\Reporting\ActivityLog;
use App\Domain\Reporting\Enums\ActivityAction;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * FR-04: the invited person joins the charity with the invited role.
 * Clicking the emailed link proves they own the address, so it also counts
 * as email verification.
 */
final class AcceptInvitation
{
    public function __construct(private readonly TenantManager $tenants) {}

    public function handle(Invitation $invitation, User $user): void
    {
        /** @var Tenant $tenant */
        $tenant = $invitation->tenant()->firstOrFail();

        DB::transaction(function () use ($invitation, $user, $tenant): void {
            $user->tenants()->syncWithoutDetaching([$tenant->id]);
            $user->forgetMemberships();

            $this->tenants->runAs($tenant, function () use ($user, $invitation): void {
                $user->syncRoles([$invitation->role->value]);
                app(ActivityLog::class)->record(ActivityAction::MemberJoined, properties: ['role' => $invitation->role->value], user: $user);
            });

            $invitation->update(['accepted_at' => now()]);
        });

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }
    }
}
