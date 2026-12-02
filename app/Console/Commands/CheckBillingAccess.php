<?php

namespace App\Console\Commands;

use App\Domain\Billing\Actions\SyncTenantAccess;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Console\Command;

/**
 * FR-10, daily (routes/console.php): charities whose free trial ended without a plan, or whose
 * payment is still missing after the grace period, become read-only; paid ones become active.
 */
class CheckBillingAccess extends Command
{
    protected $signature = 'billing:check-access';

    protected $description = 'Make charities read-only when their trial ended or their payment is overdue, and active again once paid';

    public function handle(SyncTenantAccess $sync): int
    {
        $readOnly = 0;

        Tenant::query()
            ->whereIn('status', [TenantStatus::Active, TenantStatus::ReadOnly])
            ->lazyById(100)
            ->each(function (Tenant $tenant) use ($sync, &$readOnly): void {
                if ($sync->handle($tenant) !== null) {
                    $readOnly++;
                }
            });

        $this->info("Checked. Read-only charities: {$readOnly}.");

        return self::SUCCESS;
    }
}
