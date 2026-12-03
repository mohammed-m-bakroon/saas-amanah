<?php

namespace App\Http\Controllers\Tenant;

use App\Domain\Reporting\Models\Activity;
use App\Domain\Tenancy\TenantManager;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * FR-23: the charity's activity log, newest first, page by page (cursor pagination).
 * Owners and Admins only.
 */
class ActivityController
{
    public const PER_PAGE = 30;

    public function __invoke(TenantManager $tenants): View
    {
        $tenant = $tenants->current() ?? abort(404);
        Gate::authorize('viewActivity', $tenant);

        return view('tenant.activity', [
            'tenant' => $tenant,
            'activities' => Activity::query()->with('user')->orderByDesc('created_at')->orderByDesc('id')
                ->cursorPaginate(self::PER_PAGE)->withQueryString(),
        ]);
    }
}
