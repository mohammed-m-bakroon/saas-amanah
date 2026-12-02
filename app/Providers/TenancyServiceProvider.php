<?php

namespace App\Providers;

use App\Domain\Tenancy\QueueTenancy;
use App\Domain\Tenancy\ReadOnlyGuard;
use App\Domain\Tenancy\TenantManager;
use Illuminate\Support\ServiceProvider;

class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TenantManager::class);
        $this->app->singleton(QueueTenancy::class);
    }

    public function boot(): void
    {
        $this->app->make(QueueTenancy::class)->register();
        $this->app->make(ReadOnlyGuard::class)->register();

        // Every request (including Livewire /livewire/update) ends with no tenant bound.
        $this->app->terminating(function (): void {
            $this->app->make(TenantManager::class)->forget();
        });
    }
}
