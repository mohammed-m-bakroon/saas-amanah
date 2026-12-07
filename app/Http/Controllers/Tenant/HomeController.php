<?php

namespace App\Http\Controllers\Tenant;

use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Models\Donation;
use App\Domain\Reporting\DonationStats;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

/**
 * The charity's public home page (FR-13): open campaigns (published only, drafts never show), the
 * campaigns it completed, and the live totals of the trust section.
 */
class HomeController
{
    /** Completed campaigns shown under "Completed campaigns". */
    public const COMPLETED_SHOWN = 6;

    /** Latest gifts in the "Recent gifts" strip (social proof under the hero). */
    public const RECENT_GIFTS = 5;

    public function __invoke(TenantManager $tenants): View
    {
        $tenant = $tenants->current() ?? abort(404);

        return view('tenant.home', [
            'tenant' => $tenant,
            'site' => $tenant->site(),
            'campaigns' => Campaign::query()->published()->latest()->get(),
            'completedCampaigns' => Campaign::query()->where('status', CampaignStatus::Completed)
                ->latest('updated_at')->limit(self::COMPLETED_SHOWN)->get(),
            'completedCount' => Campaign::query()->where('status', CampaignStatus::Completed)->count(),
            'totals' => DonationStats::allTime($tenant),
            // Gifts to campaigns visitors can open (never an archived one); names follow publicName().
            'recentGifts' => Donation::query()
                ->whereHas('campaign', fn (Builder $campaign) => $campaign->whereIn('status', [CampaignStatus::Published, CampaignStatus::Completed]))
                ->with('campaign:id,tenant_id,title')
                ->latest('paid_at')->latest('id')
                ->limit(self::RECENT_GIFTS)
                ->get(['id', 'tenant_id', 'campaign_id', 'amount', 'currency', 'donor_name', 'is_anonymous', 'paid_at']),
            'schema' => $this->organization($tenant),
        ]);
    }

    /**
     * schema.org NGO data for Google: only what the charity published on its site.
     *
     * @return array<string, mixed>
     */
    private function organization(Tenant $tenant): array
    {
        $site = $tenant->site();

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'NGO',
            'name' => $tenant->name,
            'url' => $tenant->url(),
            'logo' => $tenant->logoUrl(),
            'image' => $site->coverUrl(),
            'description' => $site->text('intro') ?: ($site->text('headline') ?: null),
            'email' => $site->email(),
            'telephone' => $site->phone(),
            'address' => $site->text('address') ?: null,
            'sameAs' => array_values($site->social()) ?: null,
        ], fn (mixed $value): bool => $value !== null);
    }
}
