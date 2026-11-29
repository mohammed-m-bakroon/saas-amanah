<?php

namespace App\Http\Middleware;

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
    public function __construct(private readonly TenantManager $tenants) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->tenants->current();

        if ($tenant !== null && ! $tenant->isOnboarded() && $request->user()?->can('updateSettings', $tenant)) {
            return redirect()->route('tenant.onboarding');
        }

        return $next($request);
    }
}
