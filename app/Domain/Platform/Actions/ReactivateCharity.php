<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Billing\Actions\SyncTenantAccess;
use App\Domain\Platform\Enums\AdminActionType;
use App\Domain\Platform\Models\AdminAction;
use App\Domain\Platform\Notifications\CharityReactivated;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/**
 * FR-24: lift a suspension. The charity comes back as active, then its billing decides again
 * (SyncTenantAccess): a charity without a paid plan comes back read-only.
 */
final class ReactivateCharity
{
    public function __construct(private readonly SyncTenantAccess $access) {}

    public function handle(Tenant $tenant, User $admin): void
    {
        if ($tenant->status !== TenantStatus::Suspended) {
            throw new InvalidArgumentException('Only suspended charities can be reactivated.');
        }

        $tenant->forceFill([
            'status' => TenantStatus::Active,
            'suspended_at' => null,
            'suspension_reason' => null,
        ])->save();

        AdminAction::record(AdminActionType::CharityReactivated, $admin, $tenant);
        Log::notice('Charity reactivated.', ['tenant_id' => $tenant->id, 'admin_id' => $admin->id]);

        Notification::send($tenant->owners(), (new CharityReactivated($tenant))->locale($tenant->locale()));

        $this->access->handle($tenant);
    }
}
