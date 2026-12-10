<?php

namespace App\Domain\Fundraising\Actions;

use App\Domain\Billing\Exceptions\PlanLimitReached;
use App\Domain\Billing\PlanLimits;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Fundraising\Enums\FundraiserStatus;
use App\Domain\Fundraising\Exceptions\FundraisingUnavailable;
use App\Domain\Fundraising\Models\Fundraiser;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * A supporter starts their own fundraising page under a campaign of the bound charity.
 *
 * Allowed while the charity takes donations (and is not read-only or the demo), the campaign is open and has
 * fundraising turned on, and the charity's plan includes peer-to-peer fundraising. The page goes live at once,
 * or waits for approval when the campaign asks for it. One page per supporter per campaign: asking again
 * returns the page they already have.
 */
final class StartFundraiser
{
    public function __construct(private readonly PlanLimits $limits) {}

    /**
     * Whether the page can be started at all (shown before the form, checked again on save).
     *
     * @throws FundraisingUnavailable
     * @throws PlanLimitReached
     */
    public function ensureAllowed(Tenant $tenant, Campaign $campaign): void
    {
        if (! $tenant->acceptsDonations() || $tenant->isReadOnly() || $tenant->isDemo()) {
            throw FundraisingUnavailable::forCharity();
        }

        if (! $campaign->isOpenForFundraisers()) {
            throw FundraisingUnavailable::forCampaign();
        }

        $this->limits->ensureAllowsFundraising($tenant);
    }

    /**
     * For the campaign page: offer "Fundraise for this campaign" only when it would work.
     */
    public function isAllowed(Tenant $tenant, Campaign $campaign): bool
    {
        try {
            $this->ensureAllowed($tenant, $campaign);
        } catch (FundraisingUnavailable|PlanLimitReached) {
            return false;
        }

        return true;
    }

    /**
     * `$goalAmount` is in minor units of the campaign's currency.
     *
     * @throws FundraisingUnavailable
     * @throws PlanLimitReached
     */
    /**
     * @param  string|null  $displayName  the name shown on the page; null or empty = the account name
     */
    public function handle(Tenant $tenant, Campaign $campaign, User $user, string $title, string $story, int $goalAmount, ?string $displayName = null): Fundraiser
    {
        $displayName = $displayName !== null && trim($displayName) !== '' ? trim($displayName) : null;

        if ($existing = self::existingPage($campaign, $user)) {
            return $existing;
        }

        $this->ensureAllowed($tenant, $campaign);

        $fundraiser = new Fundraiser([
            'campaign_id' => $campaign->id,
            'user_id' => $user->id,
            'display_name' => $displayName,
            'slug' => Fundraiser::newSlug($displayName ?? $user->name),
            'title' => $title,
            'story' => $story,
            'goal_amount' => $goalAmount,
            'currency' => $campaign->currency,
        ]);
        $fundraiser->status = $campaign->fundraisers_need_approval ? FundraiserStatus::Pending : FundraiserStatus::Live;

        try {
            $fundraiser->save();
        } catch (UniqueConstraintViolationException) {
            // A double click: the first request made the page.
            return self::existingPage($campaign, $user) ?? throw FundraisingUnavailable::forCampaign();
        }

        return $fundraiser;
    }

    public static function existingPage(Campaign $campaign, User $user): ?Fundraiser
    {
        return Fundraiser::query()->where('campaign_id', $campaign->id)->where('user_id', $user->id)->first();
    }
}
