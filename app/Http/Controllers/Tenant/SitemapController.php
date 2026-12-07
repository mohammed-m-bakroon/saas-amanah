<?php

namespace App\Http\Controllers\Tenant;

use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Tenancy\TenantManager;
use Illuminate\Http\Response;

/**
 * /sitemap.xml on a charity's subdomain, for search engines: the home page and every public campaign
 * page (published and completed). Drafts and archived campaigns are never listed.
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

        return response()
            ->view('tenant.sitemap', ['tenant' => $tenant, 'campaigns' => $campaigns])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
