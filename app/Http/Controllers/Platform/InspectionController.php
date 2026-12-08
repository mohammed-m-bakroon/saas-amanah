<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Platform\Inspection;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * FR-24: open a charity's dashboard read-only from /admin, and come back.
 */
class InspectionController
{
    public function store(Request $request, Tenant $tenant, Inspection $inspection): RedirectResponse
    {
        Gate::authorize('administer-platform');

        // A suspended charity's subdomain is closed to everyone.
        abort_if($tenant->status === TenantStatus::Suspended, 409);

        /** @var User $admin */
        $admin = $request->user();
        $inspection->start($admin, $tenant);

        // "See the full log" on the charity page starts on its Activity page.
        return redirect()->away($tenant->url($request->input('to') === 'activity' ? 'activity' : 'dashboard'));
    }

    public function destroy(Inspection $inspection): RedirectResponse
    {
        Gate::authorize('administer-platform');

        $tenantId = $inspection->stop();

        return $tenantId !== null && Tenant::query()->whereKey($tenantId)->exists()
            ? redirect()->route('admin.charities.show', $tenantId)
            : redirect()->route('admin.charities');
    }
}
