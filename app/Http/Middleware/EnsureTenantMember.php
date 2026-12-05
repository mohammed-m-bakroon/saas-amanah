<?php

namespace App\Http\Middleware;

use App\Domain\Platform\Inspection;
use App\Domain\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dashboard routes: the signed-in user must belong to the current charity.
 * Session cookies are shared across subdomains, so being logged in is not enough.
 * FR-24: a Super Admin who opened this charity from /admin may look too (read-only).
 */
class EnsureTenantMember
{
    public function __construct(
        private readonly TenantManager $tenants,
        private readonly Inspection $inspection,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->tenants->current();
        $user = $request->user();

        // Every request (Livewire calls too) asks the database again; the policies after this reuse the answer.
        $user?->forgetMemberships();

        abort_unless($tenant !== null && ($user?->isMemberOf($tenant) || $this->inspection->active()), 403);

        return $next($request);
    }
}
