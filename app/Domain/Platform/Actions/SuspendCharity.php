<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Enums\AdminActionType;
use App\Domain\Platform\Models\AdminAction;
use App\Domain\Platform\Notifications\CharitySuspended;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/**
 * FR-24: a Super Admin suspends a charity. ResolveTenant then answers its subdomain (site,
 * donations, dashboard) with a "suspended" page; billing jobs leave it alone (SyncTenantAccess).
 * Nothing is deleted. Only active and read-only charities can be suspended.
 */
final class SuspendCharity
{
    public function handle(Tenant $tenant, User $admin, string $reason): void
    {
        if (! in_array($tenant->status, [TenantStatus::Active, TenantStatus::ReadOnly], true)) {
            throw new InvalidArgumentException('Only active or read-only charities can be suspended.');
        }

        $tenant->forceFill([
            'status' => TenantStatus::Suspended,
            'suspended_at' => now(),
            'suspension_reason' => trim($reason),
        ])->save();

        AdminAction::record(AdminActionType::CharitySuspended, $admin, $tenant, ['reason' => $tenant->suspension_reason]);
        Log::notice('Charity suspended.', ['tenant_id' => $tenant->id, 'admin_id' => $admin->id, 'reason' => $tenant->suspension_reason]);

        Notification::send($tenant->owners(), (new CharitySuspended($tenant))->locale($tenant->locale()));
    }
}
