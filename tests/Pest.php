<?php

use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * Bind a tenant for the rest of the test (like ResolveTenant does for a request).
 */
function actingAsTenant(Tenant $tenant): Tenant
{
    app(TenantManager::class)->set($tenant);

    return $tenant;
}

/**
 * Run a callback as a tenant and restore the previous binding afterwards.
 *
 * @template T
 *
 * @param  callable(): T  $callback
 * @return T
 */
function asTenant(Tenant $tenant, callable $callback): mixed
{
    return app(TenantManager::class)->runAs($tenant, $callback);
}

/**
 * Livewire::test() for a component that lives on a charity subdomain.
 *
 * Every Livewire::test() call is its own request, and each request ends with the
 * tenant unbound. In the browser ResolveTenant (persistent middleware) binds it
 * again; Livewire::test() skips that middleware, so re-bind it here instead.
 *
 * @param  class-string  $component
 * @param  array<string, mixed>  $params
 */
function livewireAsTenant(Tenant $tenant, string $component, array $params = []): Testable
{
    actingAsTenant($tenant);
    \Livewire\on('snapshot-verified', fn () => actingAsTenant($tenant));

    return Livewire::test($component, $params);
}

/*
| Livewire through the real HTTP endpoint.
|
| Livewire::test() skips /livewire/update and its persistent middleware
| (ResolveTenant, SetLocale, auth...). Use these to test what the browser does.
*/

/**
 * Load a page and return the snapshot of its (first) Livewire component.
 */
function livewireSnapshot(string $pageUrl): string
{
    $html = (string) test()->get($pageUrl)->assertOk()->getContent();

    if (preg_match('/wire:snapshot="([^"]+)"/', $html, $match) !== 1) {
        throw new RuntimeException('No Livewire component found on '.$pageUrl);
    }

    return html_entity_decode($match[1], ENT_QUOTES);
}

/**
 * POST one action to /livewire/update on the given host, like the browser does.
 *
 * @param  array<string, mixed>  $updates
 * @param  list<mixed>  $params
 */
function livewireUpdate(string $host, string $snapshot, string $method, array $updates = [], array $params = []): TestResponse
{
    return test()->withHeader('X-Livewire', '1')->postJson(rtrim($host, '/').'/livewire/update', [
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => $updates,
            'calls' => [['path' => '', 'method' => $method, 'params' => $params]],
        ]],
    ]);
}

/**
 * The component state returned by a /livewire/update response.
 *
 * @return array{snapshot: string, data: array<string, mixed>}
 */
function livewireResult(TestResponse $response): array
{
    $snapshot = (string) $response->json('components.0.snapshot');

    return ['snapshot' => $snapshot, 'data' => json_decode($snapshot, true)['data']];
}
