<?php

namespace App\Http\Controllers\Tenant;

use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Reporting\DonationStats;
use App\Domain\Tenancy\Models\Tenant;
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
