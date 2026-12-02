<?php

namespace App\Domain\Billing\Actions;

use App\Domain\Billing\Enums\ReadOnlyReason;
use App\Domain\Billing\Notifications\CharityIsReadOnly;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use Illuminate\Support\Facades\Notification;

/**
 * FR-10: puts a charity in the status its billing calls for.
 *
 * - Payment missing for longer than `billing.grace_days` (counted from `past_due_at`) → read-only.
 * - No plan (free trial ended or subscription ended, nothing bought) → read-only right away.
 * - Otherwise → active again (the payment went through, or a plan was bought).
 *
 * Read-only keeps every record; only changes are blocked (ReadOnlyGuard). Owners get one email
 * when it starts. Pending (unverified) and suspended charities are left alone.
 * Runs after every Stripe webhook and daily from `billing:check-access`.
 */
final class SyncTenantAccess
{
    public function __construct(private readonly TenantManager $tenants) {}

    /**
     * @return ReadOnlyReason|null why the charity is read-only, or null when it is active
     */
    public function handle(Tenant $tenant): ?ReadOnlyReason
    {
        if (! in_array($tenant->status, [TenantStatus::Active, TenantStatus::ReadOnly], true)) {
            return null;
        }

        // Cashier caches the subscriptions relation; a webhook may just have changed them.
        $tenant->unsetRelation('subscriptions');

        return $this->tenants->runAs($tenant, function () use ($tenant): ?ReadOnlyReason {
            $this->trackPaymentMissing($tenant);

            $reason = $this->readOnlyReason($tenant);
            $wasReadOnly = $tenant->isReadOnly();

            $tenant->status = $reason === null ? TenantStatus::Active : TenantStatus::ReadOnly;
            $tenant->save();

            if ($reason !== null && ! $wasReadOnly) {
                Notification::send($tenant->owners(), (new CharityIsReadOnly($tenant, $reason))->locale($tenant->locale()));
            }

            return $reason;
        });
    }

    /**
     * `past_due_at` starts the grace period the first time a payment is missing, and is
     * cleared once the subscription is paid again.
     */
    private function trackPaymentMissing(Tenant $tenant): void
    {
        $subscription = $tenant->subscription();
        $missing = $subscription !== null && in_array($subscription->stripe_status, ['past_due', 'unpaid'], true);

        if ($missing && $tenant->past_due_at === null) {
            $tenant->past_due_at = now();
        } elseif (! $missing) {
            $tenant->past_due_at = null;
        }
    }

    private function readOnlyReason(Tenant $tenant): ?ReadOnlyReason
    {
        if ($tenant->past_due_at?->lte(now()->subDays((int) config('billing.grace_days')))) {
            return ReadOnlyReason::Payment;
        }

        return $tenant->currentPlan() === null ? ReadOnlyReason::NoPlan : null;
    }
}
