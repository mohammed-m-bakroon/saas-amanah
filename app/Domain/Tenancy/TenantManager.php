<?php

namespace App\Domain\Tenancy;

use App\Domain\Tenancy\Exceptions\MissingTenantException;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\URL;
use Sentry\State\Scope;

use function Sentry\configureScope;

/**
 * Holds the tenant for the current request or job. Registered as a singleton,
 * so everything in one request/job sees the same tenant.
 *
 * It also keeps spatie/laravel-permission's team id in sync, so role checks
 * always run against the bound tenant (and match nothing when none is bound).
 */
class TenantManager
{
    private ?Tenant $current = null;

    public function set(Tenant $tenant): void
    {
        $this->bind($tenant);
    }

    public function forget(): void
    {
        $this->bind(null);
    }

    public function check(): bool
    {
        return $this->current !== null;
    }

    public function current(): ?Tenant
    {
        return $this->current;
    }

    public function id(): ?int
    {
        return $this->current?->id;
    }

    /**
     * @throws MissingTenantException
     */
    public function idOrFail(): int
    {
        return $this->id() ?? throw MissingTenantException::make();
    }

    /**
     * Run a callback as another tenant, then restore whatever was bound before.
     *
     * Careful with dispatching jobs: `fn () => Job::dispatch()` returns a PendingDispatch
     * that is only queued after runAs() has restored the old tenant. Use a block closure
     * (`function () { Job::dispatch(); }`) or dispatch_sync / Bus::dispatch inside.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runAs(?Tenant $tenant, callable $callback): mixed
    {
        $previous = $this->current;
        $this->bind($tenant);

        try {
            return $callback();
        } finally {
            $this->bind($previous);
        }
    }

    private function bind(?Tenant $tenant): void
    {
        $this->current = $tenant;

        setPermissionsTeamId($tenant?->id);

        // route('tenant.*') works wherever a tenant is bound (requests, Livewire,
        // queued jobs) without passing the subdomain, and fails when none is.
        URL::defaults(['subdomain' => $tenant?->subdomain]);

        // NFR-09: errors reported to Sentry say which charity they happened for (id and subdomain only).
        configureScope(function (Scope $scope) use ($tenant): void {
            if ($tenant === null) {
                $scope->removeTag('tenant_id')->removeTag('tenant');
            } else {
                $scope->setTag('tenant_id', (string) $tenant->id)->setTag('tenant', (string) $tenant->subdomain);
            }
        });
    }
}
