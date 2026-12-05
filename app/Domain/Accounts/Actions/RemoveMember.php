<?php

namespace App\Domain\Accounts\Actions;

use App\Domain\Reporting\ActivityLog;
use App\Domain\Reporting\Enums\ActivityAction;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Removes a member from one charity: their role there and their membership.
 * Their account and their other charities are untouched.
 * Authorization (TenantPolicy::removeMember) is the caller's job.
 */
final class RemoveMember
{
    public function __construct(private readonly TenantManager $tenants) {}

    public function handle(Tenant $tenant, User $member): void
    {
        DB::transaction(function () use ($tenant, $member): void {
            $this->tenants->runAs($tenant, function () use ($member): void {
                $member->syncRoles([]);
                app(ActivityLog::class)->record(ActivityAction::MemberRemoved, properties: ['email' => $member->email]);
            });

            $tenant->users()->detach($member->id);
            $member->forgetMemberships();
        });
    }
}
