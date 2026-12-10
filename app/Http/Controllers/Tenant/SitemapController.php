<?php

namespace App\Http\Controllers\Tenant;

use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Fundraising\Enums\FundraiserStatus;
use App\Domain\Fundraising\Models\Fundraiser;
use App\Domain\Tenancy\TenantManager;
use Illuminate\Http\Response;

/**
 * /sitemap.xml on a charity's subdomain, for search engines: the home page and every public campaign
 * page (published and completed) with its supporters' public fundraising pages. Drafts, archived campaigns
 * and pending/hidden fundraising pages are never listed.
 */
class SitemapController
{
    public function __invoke(TenantManager $tenants): Response
    {
        $tenant = $tenants->current() ?? abort(404);

        $campaigns = Campaign::query()
            ->whereIn('status', [CampaignStatus::Published, CampaignStatus::Completed])
            ->latest('updated_at')
            ->get(['id', 'status', 'updated_at']);

        // Peer-to-peer pages anyone may open (live or closed), under the campaigns listed above.
        $fundraisers = Fundraiser::query()
            ->whereIn('campaign_id', $campaigns->modelKeys())
            ->whereIn('status', [FundraiserStatus::Live, FundraiserStatus::Closed])
            ->latest('updated_at')
            ->get(['id', 'slug', 'status', 'updated_at']);

        return response()
            ->view('tenant.sitemap', ['tenant' => $tenant, 'campaigns' => $campaigns, 'fundraisers' => $fundraisers])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
