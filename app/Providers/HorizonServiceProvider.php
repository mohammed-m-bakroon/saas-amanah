<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

/**
 * NFR-09: Horizon (queue dashboard at /horizon on the platform domain) for Super Admins only.
 * The route middleware in config/horizon.php already answers 404 to everyone else; this
 * gate is the second lock, also in the local environment (Horizon opens it to all there).
 */
class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    protected function authorization(): void
    {
        $this->gate();

        Horizon::auth(fn ($request): bool => Gate::forUser($request->user())->check('viewHorizon'));
    }

    protected function gate(): void
    {
        Gate::define('viewHorizon', fn (?User $user = null): bool => $user !== null && $user->can('administer-platform'));
    }
}
