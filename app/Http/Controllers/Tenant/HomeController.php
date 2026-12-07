<?php

namespace App\Http\Controllers\Tenant;

use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Reporting\DonationStats;
use App\Domain\Tenancy\TenantManager;
use Illuminate\Contracts\View\View;

/**
 * The charity's public home page (FR-13): open campaigns (published only, drafts never show), the
 * campaigns it completed, and the live totals of the trust section.
 */
class HomeController
{
    /** Completed campaigns shown under "Completed campaigns". */
    public const COMPLETED_SHOWN = 6;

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
        ]);
    }
}
