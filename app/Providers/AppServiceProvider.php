<?php

namespace App\Providers;

use App\Domain\Accounts\Listeners\ActivateTenantsOnVerification;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\SetLocale;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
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

        // Livewire's /livewire/update requests re-run these when the original page
        // had them, so components on a charity subdomain keep their tenant and locale.
        Livewire::addPersistentMiddleware([
            ResolveTenant::class,
            SetLocale::class,
        ]);
    }
}
