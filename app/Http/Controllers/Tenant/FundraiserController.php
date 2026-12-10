<?php

namespace App\Http\Controllers\Tenant;

use App\Domain\Billing\Exceptions\PlanLimitReached;
use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Models\Donation;
use App\Domain\Fundraising\Actions\StartFundraiser;
use App\Domain\Fundraising\Enums\FundraiserStatus;
use App\Domain\Fundraising\Exceptions\FundraisingUnavailable;
use App\Domain\Fundraising\Models\Fundraiser;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Models\User;
use App\Support\FieldNames;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Peer-to-peer fundraising on the charity's public site: a signed-in supporter starts their own page under
 * a campaign, and anyone can open a live page and give through it (DonationController::storeForFundraiser).
 */
class FundraiserController
{
    /** Personal goals, in whole units of the campaign's currency. */
    public const MIN_GOAL = 50;

    public const MAX_GOAL = 1_000_000;

    /** Latest gifts listed on a fundraising page (by their public name, FR-18). */
    private const RECENT_DONORS = 8;

    public function __construct(private readonly TenantManager $tenants) {}

    public function create(Request $request, Campaign $campaign, StartFundraiser $start): View|RedirectResponse
    {
        $this->ensurePublished($campaign);

        if ($existing = StartFundraiser::existingPage($campaign, $this->user($request))) {
            return redirect()->route('tenant.fundraisers.show', $existing);
        }

        try {
            $start->ensureAllowed($this->tenant(), $campaign);
            $unavailable = null;
        } catch (FundraisingUnavailable|PlanLimitReached $e) {
            $unavailable = $e->getMessage();
        }

        return view('tenant.fundraiser-create', [
            'tenant' => $this->tenant(),
            'campaign' => $campaign,
            'unavailable' => $unavailable,
        ]);
    }

    public function store(Request $request, Campaign $campaign, StartFundraiser $start): RedirectResponse
    {
        $this->ensurePublished($campaign);
        $request->merge(['goal' => Money::normalize((string) $request->input('goal', ''))]);

        /** @var array{display_name?: string|null, title: string, story: string, goal: string} $data */
        $data = $request->validate([
            'display_name' => ['nullable', 'string', 'max:60'],
            'title' => ['required', 'string', 'max:120'],
            'story' => ['required', 'string', 'max:2000'],
            'goal' => ['required', 'integer', 'min:'.self::MIN_GOAL, 'max:'.self::MAX_GOAL],
        ], [], FieldNames::for(['display_name' => 'Name shown on your page', 'title' => 'Page title', 'story' => 'Your story', 'goal' => 'Your goal']));

        try {
            $fundraiser = $start->handle(
                $this->tenant(),
                $campaign,
                $this->user($request),
                trim($data['title']),
                trim($data['story']),
                Money::toMinor($data['goal'], $campaign->currency),
                $data['display_name'] ?? null,
            );
        } catch (FundraisingUnavailable|PlanLimitReached $e) {
            return back()->withInput()->withErrors(['fundraiser' => $e->getMessage()]);
        }

        return redirect()->route('tenant.fundraisers.show', $fundraiser)->with('status', $fundraiser->status === FundraiserStatus::Pending
            ? __(':charity checks new pages before they go public. We will show it to everyone once it is approved.', ['charity' => $this->tenant()->name])
            : __('Your page is live. Share it with your friends and family.'));
    }

    public function show(Request $request, Fundraiser $fundraiser): View
    {
        $campaign = $fundraiser->campaign;
        abort_unless($campaign->isPublic() && $fundraiser->isVisibleTo($request->user()), 404);
        $tenant = $this->tenant();

        return view('tenant.fundraiser', [
            'tenant' => $tenant,
            'fundraiser' => $fundraiser,
            'campaign' => $campaign,
            'isOwner' => $fundraiser->isOwnedBy($request->user()),
            'canDonate' => $tenant->showsDonationForm() && $fundraiser->acceptsDonations(),
            'presets' => array_map('intval', (array) config('donations.preset_amounts')),
            'recentDonations' => Donation::query()
                ->where('fundraiser_id', $fundraiser->id)
                ->latest('paid_at')->latest('id')
                ->limit(self::RECENT_DONORS)
                ->get(['id', 'amount', 'currency', 'donor_name', 'is_anonymous', 'paid_at']),
        ]);
    }

    private function ensurePublished(Campaign $campaign): void
    {
        abort_unless($campaign->status === CampaignStatus::Published, 404);
    }

    private function tenant(): Tenant
    {
        return $this->tenants->current() ?? abort(404);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
