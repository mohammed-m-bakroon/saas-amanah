<?php

namespace App\Livewire\Tenant;

use App\Domain\Billing\Exceptions\PlanLimitReached;
use App\Domain\Billing\PlanLimits;
use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Exceptions\InvalidCampaignTransition;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Fundraising\Enums\FundraiserStatus;
use App\Domain\Reporting\ActivityLog;
use App\Domain\Reporting\Enums\ActivityAction;
use App\Domain\Tenancy\Attributes\AllowedWhenReadOnly;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * FR-11/FR-12: the charity's campaigns, with status changes.
 * Every member can look; only Owners and Admins can change anything.
 *
 * @property-read Tenant $tenant
 * @property-read Collection<int, Campaign> $campaigns
 */
#[Layout('components.layouts.dashboard')]
class Campaigns extends Component
{
    public ?string $status = null;

    public ?string $error = null;

    /** Filled by the search box in the dashboard header (?search=…). */
    #[Url(except: '')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('viewCampaigns', $this->tenant);

        $this->status = session('status');
    }

    #[Computed]
    public function tenant(): Tenant
    {
        return app(TenantManager::class)->current() ?? abort(404);
    }

    /**
     * Working campaigns first (draft, published), then finished ones; newest first inside each group.
     * The search matches the title in any language, so an Arabic or English word both find it.
     *
     * @return Collection<int, Campaign>
     */
    #[Computed]
    public function campaigns(): Collection
    {
        $order = array_flip(array_column(CampaignStatus::cases(), 'value'));
        $needle = trim($this->search);

        return Campaign::query()
            ->withCount(['fundraisers as pending_fundraisers_count' => fn (Builder $query) => $query->where('status', FundraiserStatus::Pending)])
            ->latest()->get()
            ->when($needle !== '', fn (Collection $campaigns): Collection => $campaigns->filter(
                fn (Campaign $campaign): bool => collect($campaign->getTranslations('title'))
                    ->contains(fn (mixed $title): bool => is_string($title) && mb_stripos($title, $needle) !== false)
            ))
            ->sortBy(fn (Campaign $campaign): int => $order[$campaign->status->value], SORT_NUMERIC)
            ->values();
    }

    #[AllowedWhenReadOnly]
    public function clearSearch(): void
    {
        $this->search = '';
        unset($this->campaigns);
    }

    /**
     * FR-09: publishing counts against the plan's published-campaign limit.
     */
    public function publish(int $campaignId, PlanLimits $limits): void
    {
        $this->authorize('manageCampaigns', $this->tenant);

        try {
            $limits->ensureCanPublishCampaign($this->tenant);
        } catch (PlanLimitReached $exception) {
            $this->status = null;
            $this->error = $exception->getMessage();

            return;
        }

        $this->moveTo($campaignId, CampaignStatus::Published, __('The campaign is published.'));
    }

    public function complete(int $campaignId): void
    {
        $this->moveTo($campaignId, CampaignStatus::Completed, __('The campaign is marked as completed.'));
    }

    public function archive(int $campaignId): void
    {
        $this->moveTo($campaignId, CampaignStatus::Archived, __('The campaign is archived.'));
    }

    /**
     * Only drafts can be deleted: once published, a campaign may have donations.
     */
    public function delete(int $campaignId): void
    {
        $this->authorize('manageCampaigns', $this->tenant);

        $campaign = Campaign::query()->where('status', CampaignStatus::Draft)->findOrFail($campaignId);

        if ($campaign->image_path !== null) {
            Storage::disk(Campaign::IMAGE_DISK)->delete($campaign->image_path);
        }
        $campaign->delete();
        app(ActivityLog::class)->record(ActivityAction::CampaignDeleted, $campaign, ['title' => $campaign->getTranslations('title')]);

        $this->flash(__('The draft was deleted.'));
    }

    public function render(): View
    {
        return view('livewire.tenant.campaigns')->title(__('Campaigns'));
    }

    private function moveTo(int $campaignId, CampaignStatus $to, string $message): void
    {
        $this->authorize('manageCampaigns', $this->tenant);

        $campaign = Campaign::query()->findOrFail($campaignId);

        try {
            $campaign->transitionTo($to);
        } catch (InvalidCampaignTransition $exception) {
            $this->status = null;
            $this->error = $exception->getMessage();

            return;
        }

        $action = match ($to) {
            CampaignStatus::Published => ActivityAction::CampaignPublished,
            CampaignStatus::Completed => ActivityAction::CampaignCompleted,
            default => ActivityAction::CampaignArchived,
        };
        app(ActivityLog::class)->record($action, $campaign, ['title' => $campaign->getTranslations('title')]);

        $this->flash($message);
    }

    private function flash(string $message): void
    {
        $this->error = null;
        $this->status = $message;
        unset($this->campaigns);
    }
}
