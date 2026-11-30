<?php

namespace App\Http\Controllers\Tenant;

use App\Domain\Accounts\Models\Invitation;
use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Tenancy\TenantManager;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/**
 * The charity's overview page: a few counts and the latest campaigns.
 * Donation KPIs (FR-22) join this page once donations exist.
 */
class DashboardController extends Controller
{
    public function __invoke(TenantManager $tenants): View
    {
        $tenant = $tenants->current() ?? abort(404);

        /** @var array<string, int> $byStatus */
        $byStatus = Campaign::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();

        return view('tenant.dashboard', [
            'tenant' => $tenant,
            'publishedCount' => $byStatus[CampaignStatus::Published->value] ?? 0,
            'draftCount' => $byStatus[CampaignStatus::Draft->value] ?? 0,
            'memberCount' => $tenant->users()->count(),
            'pendingInvitationCount' => Invitation::query()->whereNull('accepted_at')->where('expires_at', '>', now())->count(),
            'recentCampaigns' => Campaign::query()
                ->where('status', '!=', CampaignStatus::Archived)
                ->latest()
                ->limit(5)
                ->get(),
        ]);
    }
}
