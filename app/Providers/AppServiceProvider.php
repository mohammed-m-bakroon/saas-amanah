<?php

namespace App\Providers;

use App\Domain\Accounts\Listeners\ActivateTenantsOnVerification;
use App\Domain\Tenancy\Models\Tenant;
use App\Http\Middleware\EnsureTenantMember;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\SetLocale;
use App\Policies\TenantPolicy;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Event::listen(Verified::class, ActivateTenantsOnVerification::class);

        // Models outside app/Models are not auto-discovered.
        Gate::policy(Tenant::class, TenantPolicy::class);

        // Livewire's /livewire/update requests re-run these when the original page
        // had them, so components on a charity subdomain keep their tenant, locale
        // and access checks.
        Livewire::addPersistentMiddleware([
            ResolveTenant::class,
            SetLocale::class,
            EnsureEmailIsVerified::class,
            EnsureTenantMember::class,
        ]);
    }
}
