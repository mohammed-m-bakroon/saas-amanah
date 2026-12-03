<?php

namespace App\Http\Middleware;

use App\Domain\Platform\Inspection;
use App\Domain\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * FR-03: until the wizard is finished, people who can finish it (Owner/Admin)
 * are sent there. Other members see the dashboard as usual.
 */
class EnsureTenantOnboarded
{
    public function __construct(
        private readonly TenantManager $tenants,
        private readonly Inspection $inspection,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->tenants->current();

        // A Super Admin viewing the charity (FR-24) can't finish the wizard, so they see the dashboard.
        if ($tenant !== null && ! $tenant->isOnboarded() && ! $this->inspection->active() && $request->user()?->can('updateSettings', $tenant)) {
            return redirect()->route('tenant.onboarding');
        }

        return $next($request);
    }
}
