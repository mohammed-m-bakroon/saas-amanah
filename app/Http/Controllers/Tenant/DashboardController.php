<?php

namespace App\Http\Controllers\Tenant;

use App\Domain\Accounts\Models\Invitation;
use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Models\Donation;
use App\Domain\Donations\Models\RecurringDonation;
use App\Domain\Donors\Models\Donor;
use App\Domain\Fundraising\Enums\FundraiserStatus;
use App\Domain\Fundraising\Models\Fundraiser;
use App\Domain\Reporting\DonationStats;
use App\Domain\Reporting\Models\Activity;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The charity's overview page: donation numbers (FR-22, from the daily summaries), counts, the
 * latest campaigns, a "needs attention" list and, for Owners/Admins, recent activity (FR-23).
 */
class DashboardController extends Controller
{
    private const RECENT_ACTIVITY = 5;

    /** Days in the overview's donations chart. */
    public const CHART_DAYS = 30;

    private const LATEST_DONATIONS = 6;

    /** Published campaigns drawn as progress bars in the "Published campaigns" card. */
    private const PROGRESS_BARS = 12;

    /** Campaigns ending within this many days are listed under "Needs attention". */
    public const ENDING_SOON_DAYS = 7;

    private const MAX_CAMPAIGN_ALERTS = 4;

    /** Owners are reminded this many days before the free trial ends. */
    private const TRIAL_WARNING_DAYS = 3;

    public function __invoke(Request $request, TenantManager $tenants): View
    {
        $tenant = $tenants->current() ?? abort(404);
        /** @var User $user */
        $user = $request->user();

        /** @var array<string, int> $byStatus */
        $byStatus = Campaign::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();

        $publishedCount = $byStatus[CampaignStatus::Published->value] ?? 0;
        $draftCount = $byStatus[CampaignStatus::Draft->value] ?? 0;

        return view('tenant.dashboard', [
            'tenant' => $tenant,
            'publishedCount' => $publishedCount,
            'draftCount' => $draftCount,
            'endingSoonCount' => $this->endingSoon()->count(),
            'memberCount' => $tenant->users()->count(),
            'pendingInvitationCount' => Invitation::query()->whereNull('accepted_at')->where('expires_at', '>', now())->count(),
            'recentCampaigns' => Campaign::query()
                ->where('status', '!=', CampaignStatus::Archived)
                ->latest()
                ->limit(5)
                ->get(),
            'alerts' => $this->alerts($tenant, $user, $publishedCount, $draftCount),
            'donationStats' => DonationStats::for($tenant),
            'dailyDonations' => DonationStats::daily($tenant, self::CHART_DAYS),
            // Mini charts in the stat cards.
            'newDonorsDaily' => DonationStats::countsPerDay(Donor::query(), 'first_donated_at', self::CHART_DAYS),
            'newMonthlyGiftsDaily' => DonationStats::countsPerDay(RecurringDonation::query(), 'created_at', self::CHART_DAYS),
            'publishedProgress' => Campaign::query()->where('status', CampaignStatus::Published)->latest()
                ->limit(self::PROGRESS_BARS)->get()->map(fn (Campaign $campaign): int => $campaign->progressPercent())->all(),
            'latestDonations' => Donation::query()->with('campaign')->latest('paid_at')->latest('id')->limit(self::LATEST_DONATIONS)->get(),
            'recentActivity' => $user->can('viewActivity', $tenant)
                ? Activity::query()->with('user')->orderByDesc('created_at')->orderByDesc('id')->limit(self::RECENT_ACTIVITY)->get()
                : null,
        ]);
    }

    /**
     * What an Owner/Admin should look at now. Each alert only shows to people who can act on it.
     *
     * @return list<array{tone: 'warning'|'info', title: string, body: string, url: string, action: string}>
     */
    private function alerts(Tenant $tenant, User $user, int $publishedCount, int $draftCount): array
    {
        $alerts = [];

        if ($user->can('manageBilling', $tenant) && ($billing = $this->billingAlert($tenant)) !== null) {
            $alerts[] = $billing;
        }

        if ($user->can('managePayments', $tenant) && ! $tenant->acceptsDonations()) {
            $alerts[] = [
                'tone' => 'warning',
                'title' => $tenant->stripe_account_id === null ? __('Connect Stripe to accept donations') : __('Finish setting up Stripe'),
                'body' => __('Donors cannot give until your charity’s Stripe account is ready.'),
                'url' => route('tenant.payments'),
                'action' => __('Open payments'),
            ];
        }

        if ($user->can('manageCampaigns', $tenant)) {
            $ended = Campaign::query()->published()->whereNotNull('ends_at')->where('ends_at', '<', now())
                ->orderBy('ends_at')->limit(self::MAX_CAMPAIGN_ALERTS)->get();
            foreach ($ended as $campaign) {
                $alerts[] = [
                    'tone' => 'warning',
                    'title' => __('“:title” has ended', ['title' => $campaign->title]),
                    'body' => __('Its end date has passed, but donors still see it. Mark it as completed.'),
                    'url' => route('tenant.campaigns'),
                    'action' => __('Go to campaigns'),
                ];
            }

            foreach ($this->endingSoon()->limit(self::MAX_CAMPAIGN_ALERTS)->get() as $campaign) {
                $alerts[] = [
                    'tone' => 'info',
                    'title' => __('“:title” ends soon', ['title' => $campaign->title]),
                    'body' => __('It ends on :date. Share it once more before then.', ['date' => $campaign->ends_at?->translatedFormat('j F Y')]),
                    'url' => route('tenant.campaigns.edit', $campaign),
                    'action' => __('Edit campaign'),
                ];
            }

            $pending = Fundraiser::query()->where('status', FundraiserStatus::Pending)
                ->selectRaw('campaign_id, count(*) as aggregate')->groupBy('campaign_id')->pluck('aggregate', 'campaign_id');
            if ($pending->isNotEmpty()) {
                $count = (int) $pending->sum();
                $alerts[] = [
                    'tone' => 'warning',
                    'title' => trans_choice(':count fundraising page is waiting for your approval|:count fundraising pages are waiting for your approval', $count),
                    'body' => __('Supporters made their own pages for your campaigns. Nobody else sees them until you approve them.'),
                    // One campaign → straight to its waiting pages; several → the campaigns list (badges show where).
                    'url' => $pending->count() === 1
                        ? route('tenant.campaigns.fundraisers', ['campaign' => $pending->keys()->first(), 'filter' => FundraiserStatus::Pending->value])
                        : route('tenant.campaigns'),
                    'action' => __('Review pages'),
                ];
            }

            if ($publishedCount === 0 && $draftCount > 0) {
                $alerts[] = [
                    'tone' => 'info',
                    'title' => trans_choice('You have :count draft waiting|You have :count drafts waiting', $draftCount),
                    'body' => __('Donors cannot see drafts. Publish one to start collecting donations.'),
                    'url' => route('tenant.campaigns'),
                    'action' => __('Go to campaigns'),
                ];
            }
        }

        if ($user->can('manageTeam', $tenant)) {
            $expired = Invitation::query()->whereNull('accepted_at')->where('expires_at', '<=', now())->count();
            if ($expired > 0) {
                $alerts[] = [
                    'tone' => 'warning',
                    'title' => trans_choice(':count invitation has expired|:count invitations have expired', $expired),
                    'body' => __('These people can no longer join. Resend the invitation from the Team page.'),
                    'url' => route('tenant.team'),
                    'action' => __('Open team'),
                ];
            }
        }

        $site = $tenant->site();
        if ($user->can('updateSettings', $tenant) && $site->coverPath() === null && $site->text('headline') === '') {
            $alerts[] = [
                'tone' => 'info',
                'title' => __('Your public site is still plain'),
                'body' => __('Add a cover photo and a headline so donors know who you are.'),
                'url' => route('tenant.site'),
                'action' => __('Edit site'),
            ];
        }

        return $alerts;
    }

    /**
     * A failed payment, or a free trial that is about to end or has ended without a plan.
     *
     * @return array{tone: string, title: string, body: string, url: string, action: string}|null
     */
    private function billingAlert(Tenant $tenant): ?array
    {
        $subscription = $tenant->subscription();
        $url = route('tenant.billing');

        if ($subscription?->valid()) {
            return $subscription->pastDue() ? [
                'tone' => 'warning',
                'title' => __('Your last payment failed'),
                'body' => __('Update your card to keep your plan.'),
                'url' => $url,
                'action' => __('Open billing'),
            ] : null;
        }

        if ($tenant->hasExpiredGenericTrial()) {
            return [
                'tone' => 'warning',
                'title' => __('Your free trial has ended'),
                'body' => __('Choose a plan to keep running your campaigns.'),
                'url' => $url,
                'action' => __('Choose a plan'),
            ];
        }

        if ($tenant->onGenericTrial() && $tenant->trial_ends_at?->lte(now()->addDays(self::TRIAL_WARNING_DAYS))) {
            $days = max(1, (int) ceil(now()->diffInDays($tenant->trial_ends_at)));

            return [
                'tone' => 'info',
                'title' => trans_choice('Your free trial ends in :count day|Your free trial ends in :count days', $days),
                'body' => __('Choose a plan now and you keep the remaining trial days.'),
                'url' => $url,
                'action' => __('Choose a plan'),
            ];
        }

        return null;
    }

    /**
     * @return Builder<Campaign>
     */
    private function endingSoon(): Builder
    {
        return Campaign::query()->published()
            ->whereBetween('ends_at', [now(), now()->addDays(self::ENDING_SOON_DAYS)])
            ->orderBy('ends_at');
    }
}
