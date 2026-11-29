<?php

namespace App\Http\Middleware;

use App\Domain\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dashboard routes: the signed-in user must belong to the current charity.
 * Session cookies are shared across subdomains, so being logged in is not enough.
 */
class EnsureTenantMember
{
    public function __construct(private readonly TenantManager $tenants) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->tenants->current();

        abort_unless($tenant !== null && $request->user()?->isMemberOf($tenant), 403);

        return $next($request);
    }
}
