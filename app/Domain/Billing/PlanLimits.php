<?php

namespace App\Domain\Billing;

use App\Domain\Accounts\Models\Invitation;
use App\Domain\Billing\Exceptions\PlanLimitReached;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * FR-09: what the charity's plan allows (config/billing.php `limits`, null = unlimited).
 *
 * - Published campaigns count against `active_campaigns`.
 * - Members plus pending (not expired) invitations count against `team_members`, so accepting
 *   an invitation never goes over the limit.
 * - No plan (trial ended, nothing bought) allows nothing new; existing data is never touched.
 *   After a downgrade, campaigns and members above the new limit stay; only new ones are blocked.
 */
final class PlanLimits
{
    public const CAMPAIGNS = 'active_campaigns';

    public const TEAM_MEMBERS = 'team_members';

    /** On/off feature: supporters may start their own fundraising pages. */
    public const FUNDRAISING = 'peer_to_peer';

    public function __construct(private readonly TenantManager $tenants) {}

    /**
     * Peer-to-peer fundraising. Only new pages need it: after a downgrade, existing pages keep
     * taking gifts (downgrades never take anything down).
     */
    public function allowsFundraising(Tenant $tenant): bool
    {
        return $tenant->currentPlan()?->allows(self::FUNDRAISING) ?? false;
    }

    /**
     * @throws PlanLimitReached
     */
    public function ensureAllowsFundraising(Tenant $tenant): void
    {
        if (! $this->allowsFundraising($tenant)) {
            throw PlanLimitReached::fundraising();
        }
    }

    /**
     * @return array{used: int, limit: int|null}
     */
    public function campaignUsage(Tenant $tenant): array
    {
        return [
            'used' => $this->tenants->runAs($tenant, fn (): int => Campaign::query()->published()->count()),
            'limit' => $this->limit($tenant, self::CAMPAIGNS),
        ];
    }

    /**
     * @return array{used: int, limit: int|null}
     */
    public function teamUsage(Tenant $tenant): array
    {
        return [
            'used' => $tenant->users()->count() + $this->tenants->runAs($tenant, fn (): int => $this->pendingInvitations()->count()),
            'limit' => $this->limit($tenant, self::TEAM_MEMBERS),
        ];
    }

    /**
     * @throws PlanLimitReached
     */
    public function ensureCanPublishCampaign(Tenant $tenant): void
    {
        ['used' => $used, 'limit' => $limit] = $this->campaignUsage($tenant);

        if ($limit !== null && $used >= $limit) {
            throw PlanLimitReached::campaigns($tenant->currentPlan());
        }
    }

    /**
     * Check a whole batch before anything is sent. An address that already has a pending
     * invitation only refreshes it, so it needs no new seat.
     *
     * @param  list<string>  $emails
     *
     * @throws PlanLimitReached
     */
    public function ensureCanInvite(Tenant $tenant, array $emails): void
    {
        ['used' => $used, 'limit' => $limit] = $this->teamUsage($tenant);

        if ($limit === null) {
            return;
        }

        $emails = array_values(array_unique(array_map(fn (string $email): string => Str::lower(trim($email)), $emails)));
        $alreadyPending = $this->tenants->runAs($tenant, fn (): int => $this->pendingInvitations()->whereIn('email', $emails)->count());
        $seatsNeeded = count($emails) - $alreadyPending;

        if ($seatsNeeded > 0 && $used + $seatsNeeded > $limit) {
            throw PlanLimitReached::teamMembers($tenant->currentPlan(), max(0, $limit - $used));
        }
    }

    private function limit(Tenant $tenant, string $name): ?int
    {
        $plan = $tenant->currentPlan();

        return $plan === null ? 0 : $plan->limit($name);
    }

    /**
     * @return Builder<Invitation>
     */
    private function pendingInvitations(): Builder
    {
        return Invitation::query()->whereNull('accepted_at')->where('expires_at', '>', now());
    }
}
