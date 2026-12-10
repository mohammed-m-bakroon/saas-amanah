<?php

namespace App\Livewire\Tenant;

use App\Domain\Billing\PlanLimits;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Fundraising\Actions\ChangeFundraiserStatus;
use App\Domain\Fundraising\Enums\FundraiserStatus;
use App\Domain\Fundraising\Exceptions\InvalidFundraiserTransition;
use App\Domain\Fundraising\Models\Fundraiser;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Peer-to-peer fundraising, the charity's side: every supporter page of one campaign, filtered by status, with
 * approve / hide / show again / close (ChangeFundraiserStatus). Owners and Admins (manageCampaigns).
 *
 * Filter and paging are plain links (GET), so they also work while the charity is read-only; the status
 * buttons are Livewire actions and are refused then like every other write.
 *
 * @property-read Tenant $tenant
 * @property-read Campaign $campaign
 * @property-read Paginator<int, Fundraiser> $fundraisers
 * @property-read array<string, int> $counts
 */
#[Layout('components.layouts.dashboard')]
class CampaignFundraisers extends Component
{
    public const PER_PAGE = 25;

    #[Locked]
    public int $campaignId;

    /** A FundraiserStatus value, or empty for every page. */
    #[Url]
    public string $filter = '';

    #[Url]
    public int $page = 1;

    public ?string $status = null;

    public ?string $error = null;

    public function mount(Campaign $campaign): void
    {
        $this->authorize('manageCampaigns', $this->tenant);

        $this->campaignId = $campaign->id;
        if (FundraiserStatus::tryFrom($this->filter) === null) {
            $this->filter = '';
        }
        $this->page = max(1, $this->page);
    }

    #[Computed]
    public function tenant(): Tenant
    {
        return app(TenantManager::class)->current() ?? abort(404);
    }

    #[Computed]
    public function campaign(): Campaign
    {
        return Campaign::query()->findOrFail($this->campaignId);
    }

    /**
     * @return Paginator<int, Fundraiser>
     */
    #[Computed]
    public function fundraisers(): Paginator
    {
        return Fundraiser::query()
            ->where('campaign_id', $this->campaignId)
            ->when(FundraiserStatus::tryFrom($this->filter), fn ($query, FundraiserStatus $status) => $query->where('status', $status))
            ->with('user')
            ->latest()
            ->latest('id')
            ->simplePaginate(self::PER_PAGE, page: $this->page)
            ->withPath(route('tenant.campaigns.fundraisers', $this->campaignId))
            ->appends(array_filter(['filter' => $this->filter]));
    }

    /**
     * Pages per status ('' = all) for the filter tabs.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function counts(): array
    {
        $perStatus = Fundraiser::query()->where('campaign_id', $this->campaignId)
            ->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status')
            ->map(fn (mixed $count): int => (int) $count)->all();

        $counts = ['' => array_sum($perStatus)];
        foreach (FundraiserStatus::cases() as $status) {
            $counts[$status->value] = $perStatus[$status->value] ?? 0;
        }

        return $counts;
    }

    public function changeStatus(int $fundraiserId, string $to): void
    {
        $this->authorize('manageCampaigns', $this->tenant);
        $this->reset('status', 'error');

        $next = FundraiserStatus::tryFrom($to) ?? abort(422);
        $fundraiser = Fundraiser::query()->where('campaign_id', $this->campaignId)->findOrFail($fundraiserId);

        try {
            app(ChangeFundraiserStatus::class)->handle($fundraiser, $next);
        } catch (InvalidFundraiserTransition $exception) {
            $this->error = $exception->getMessage();

            return;
        }

        unset($this->fundraisers, $this->counts);
        $this->status = match ($next) {
            FundraiserStatus::Live => __('“:title” is live.', ['title' => $fundraiser->title]),
            FundraiserStatus::Hidden => __('“:title” is hidden from the public.', ['title' => $fundraiser->title]),
            FundraiserStatus::Closed, FundraiserStatus::Pending => __('“:title” is closed.', ['title' => $fundraiser->title]),
        };
    }

    public function render(): View
    {
        return view('livewire.tenant.campaign-fundraisers', [
            'planAllows' => app(PlanLimits::class)->allowsFundraising($this->tenant),
        ])->title(__('Fundraisers'));
    }
}
