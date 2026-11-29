<?php

namespace App\Http\Middleware;

use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every tenant request passes here first: {subdomain}.{central_domain} → Tenant.
 * Nothing behind this middleware runs without a bound tenant.
 */
class ResolveTenant
{
    public function __construct(private readonly TenantManager $tenants) {}

    public function handle(Request $request, Closure $next): Response
    {
        $subdomain = $this->subdomainFrom($request->getHost());

        $tenant = $subdomain === null
            ? null
            : Tenant::query()->where('subdomain', $subdomain)->first();

        abort_if($tenant === null, 404);
        abort_unless($tenant->status->canBeVisited(), 403);

        $this->tenants->set($tenant);

        // Controllers get the tenant from TenantManager, not from a route parameter.
        $request->route()?->forgetParameter('subdomain');

        // route('tenant.*') works inside a tenant request without passing the subdomain.
        URL::defaults(['subdomain' => $tenant->subdomain]);

        // No unbinding here: Livewire replays this middleware in a separate pipeline
        // *before* running the component action, so a `finally { forget() }` would
        // unbind the tenant too early. TenancyServiceProvider unbinds when the
        // request terminates instead.
        return $next($request);
    }

    private function subdomainFrom(string $host): ?string
    {
        $suffix = '.'.strtolower((string) config('tenancy.central_domain'));
        $host = strtolower($host);

        if (! str_ends_with($host, $suffix)) {
            return null;
        }

        $subdomain = substr($host, 0, -strlen($suffix));

        // One label only: "a.b.amanah.test" is not a tenant.
        return $subdomain !== '' && ! str_contains($subdomain, '.') ? $subdomain : null;
    }
}
