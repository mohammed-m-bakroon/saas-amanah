<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Billing\Actions\SyncTenantAccess;
use App\Domain\Platform\Enums\AdminActionType;
use App\Domain\Platform\Models\AdminAction;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * FR-24: a Super Admin gives a charity more free-trial days (Cashier's generic trial on the
 * tenant, no Stripe call). Days are added to the trial's end, or to today when it already ended;
 * then SyncTenantAccess decides again, so a charity made read-only by an ended trial opens again.
 */
final class ExtendTrial
{
    /** The choices offered in the panel. */
    public const DAYS = [7, 14];

    public function __construct(
        private readonly SyncTenantAccess $access,
        private readonly TenantManager $tenants,
    ) {}

    public function handle(Tenant $tenant, User $admin, int $days): void
    {
        if (! in_array($days, self::DAYS, true)) {
            throw new InvalidArgumentException('A trial is extended by '.implode(' or ', self::DAYS).' days.');
        }

        if (! self::canExtend($tenant, $this->tenants)) {
            throw new DomainException('Only an active or read-only charity without a paid subscription can get more trial days.');
        }

        $from = $tenant->trial_ends_at?->isFuture() ? $tenant->trial_ends_at : now();
        $tenant->forceFill(['trial_ends_at' => $from->copy()->addDays($days)])->save();

        AdminAction::record(AdminActionType::TrialExtended, $admin, $tenant, [
            'days' => $days,
            'trial_ends_at' => $tenant->trial_ends_at?->toIso8601String(),
        ]);
        Log::notice('Free trial extended.', ['tenant_id' => $tenant->id, 'admin_id' => $admin->id, 'days' => $days]);

        $this->access->handle($tenant);
    }

    /**
     * Paying charities don't need a trial; suspended and unverified ones can't use it.
     */
    public static function canExtend(Tenant $tenant, TenantManager $tenants): bool
    {
        if (! in_array($tenant->status, [TenantStatus::Active, TenantStatus::ReadOnly], true)) {
            return false;
        }

        return ! $tenants->runAs($tenant, fn (): bool => (bool) $tenant->subscription()?->valid());
    }
}
