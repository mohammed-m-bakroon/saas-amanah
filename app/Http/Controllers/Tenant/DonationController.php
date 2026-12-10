<?php

namespace App\Http\Controllers\Tenant;

use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Campaigns\Models\CampaignUpdate;
use App\Domain\Donations\Contracts\PaymentGateway;
use App\Domain\Donations\Exceptions\PaymentGatewayError;
use App\Domain\Donations\Models\Donation;
use App\Domain\Fundraising\Actions\StartFundraiser;
use App\Domain\Fundraising\Enums\FundraiserStatus;
use App\Domain\Fundraising\Models\Fundraiser;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Http\Requests\StartDonationRequest;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * FR-14 → FR-16: the public donation page of a campaign, for guests. Only published campaigns
 * exist here. Paying happens in Stripe Checkout on the charity's own account. The donation is
 * recorded from what Stripe says (webhook, or the session read again on the thanks page), never
 * from what the browser says.
 */
class DonationController
{
    /** Latest gifts listed on the campaign page (by their public name, FR-18). */
    private const RECENT_DONORS = 8;

    /** Latest campaign updates on the campaign page. */
    private const UPDATES_SHOWN = 20;

    /** Supporter pages in the campaign page's "Top fundraisers" list. */
    public const TOP_FUNDRAISERS = 5;

    public function __construct(private readonly TenantManager $tenants) {}

    /**
     * The campaign page: story, live progress, recent donors, sharing and the donation form. Completed
     * campaigns stay visible (without the form) so donors can see what was achieved.
     */
    public function show(Campaign $campaign): View
    {
        abort_unless($campaign->isPublic(), 404);
        $tenant = $this->tenant();

        return view('tenant.donate', [
            'tenant' => $tenant,
            'campaign' => $campaign,
            'canDonate' => $tenant->showsDonationForm() && $campaign->isOpenForDonations(),
            'canFundraise' => app(StartFundraiser::class)->isAllowed($tenant, $campaign),
            'presets' => array_map('intval', (array) config('donations.preset_amounts')),
            'updates' => CampaignUpdate::query()
                ->where('campaign_id', $campaign->id)
                ->latest()->latest('id')
                ->limit(self::UPDATES_SHOWN)
                ->get(),
            'topFundraisers' => Fundraiser::query()
                ->where('campaign_id', $campaign->id)
                ->whereIn('status', [FundraiserStatus::Live, FundraiserStatus::Closed])
                ->where('raised_amount', '>', 0)
                ->orderByDesc('raised_amount')->orderBy('id')
                ->limit(self::TOP_FUNDRAISERS)
                ->with('user:id,name')
                ->get(),
            'recentDonations' => Donation::query()
                ->where('campaign_id', $campaign->id)
                ->latest('paid_at')->latest('id')
                ->limit(self::RECENT_DONORS)
                ->get(['id', 'amount', 'currency', 'donor_name', 'is_anonymous', 'paid_at']),
        ]);
    }

    public function store(StartDonationRequest $request, Campaign $campaign, PaymentGateway $gateway): Response
    {
        $this->ensurePublished($campaign);

        return $this->startCheckout($request, $campaign, $gateway, route('tenant.donate', $campaign));
    }

    /**
     * A gift on a supporter's fundraising page: the same checkout, and the gift counts toward the page too.
     */
    public function storeForFundraiser(StartDonationRequest $request, Fundraiser $fundraiser, PaymentGateway $gateway): Response
    {
        $campaign = $fundraiser->campaign;
        $this->ensurePublished($campaign);
        $page = route('tenant.fundraisers.show', $fundraiser);

        if (! $fundraiser->acceptsDonations()) {
            return $this->backWithError($page, __('This fundraising page is not taking donations right now.'));
        }

        return $this->startCheckout($request, $campaign, $gateway, $page, $fundraiser);
    }

    /**
     * `$page` = where the form is: the donor returns there when they cancel or something is wrong.
     */
    private function startCheckout(StartDonationRequest $request, Campaign $campaign, PaymentGateway $gateway, string $page, ?Fundraiser $fundraiser = null): Response
    {
        $tenant = $this->tenant();

        if ($tenant->isDemo()) {
            return $this->backWithError($page, __('This is a demo charity, so no real donations are taken.'));
        }

        if (! $tenant->acceptsDonations() || ! $campaign->isOpenForDonations()) {
            return $this->backWithError($page, __('This campaign is not taking donations right now.'));
        }

        try {
            $url = $gateway->donationCheckoutUrl(
                $tenant,
                $campaign,
                Money::toMinor((string) $request->wholeAmount(), $campaign->currency),
                $request->frequency(),
                // Stripe fills in {CHECKOUT_SESSION_ID}; the braces must stay unencoded.
                successUrl: route('tenant.donate.thanks', $campaign).'?session_id={CHECKOUT_SESSION_ID}',
                cancelUrl: $page,
                anonymous: $request->isAnonymous(),
                fundraiser: $fundraiser,
            );
        } catch (PaymentGatewayError $e) {
            report($e);

            return $this->backWithError($page, __('Payments are not available right now. Please try again in a few minutes.'));
        }

        return redirect()->away($url, 303);
    }

    public function thanks(Request $request, Campaign $campaign, PaymentGateway $gateway): View
    {
        $this->ensurePublished($campaign);
        $tenant = $this->tenant();

        // Stripe puts the Checkout Session id here. It is only a hint: the gateway reads the session
        // from the charity's account and records it only if it is paid and belongs to this charity.
        $sessionId = $request->query('session_id');
        if (is_string($sessionId) && preg_match('/^cs_[A-Za-z0-9_]{1,250}$/', $sessionId) === 1) {
            try {
                $gateway->confirmCheckout($tenant, $sessionId);
            } catch (PaymentGatewayError $e) {
                report($e);
            }
        }

        return view('tenant.donate-thanks', ['tenant' => $tenant, 'campaign' => $campaign]);
    }

    private function ensurePublished(Campaign $campaign): void
    {
        abort_unless($campaign->status === CampaignStatus::Published, 404);
    }

    private function tenant(): Tenant
    {
        return $this->tenants->current() ?? abort(404);
    }

    private function backWithError(string $page, string $message): RedirectResponse
    {
        return redirect()->to($page)->withInput()->withErrors(['donation' => $message]);
    }
}
