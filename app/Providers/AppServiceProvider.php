<?php

namespace App\Providers;

use App\Domain\Accounts\Listeners\ActivateTenantsOnVerification;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Donations\Contracts\PaymentGateway;
use App\Domain\Donations\Gateways\StripeGateway;
use App\Domain\Platform\SystemHealth;
use App\Domain\Tenancy\Models\Tenant;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\EnsureTenantMember;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use App\Policies\TenantPolicy;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Cashier\Cashier;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The webhook route is registered on the central domain in bootstrap/app.php.
        Cashier::ignoreRoutes();

        // Donations go through Stripe Connect for now; another provider can replace it here.
        $this->app->singleton(PaymentGateway::class, StripeGateway::class);
    }

    public function boot(): void
    {
        // The charity is the billable customer; subscriptions are tenant-scoped.
        Cashier::useCustomerModel(Tenant::class);
        Cashier::useSubscriptionModel(Subscription::class);
        // A failed payment keeps the plan during the grace period (FR-10).
        Cashier::keepPastDueSubscriptionsActive();

        Event::listen(Verified::class, ActivateTenantsOnVerification::class);

        // NFR-04: in production, refuse passwords found in known data breaches (Have I Been Pwned:
        // only the first 5 characters of the password's SHA-1 hash leave the server).
        Password::defaults(fn () => $this->app->isProduction() ? Password::min(8)->uncompromised() : Password::min(8));

        // FR-24: daily tasks report in, so the admin panel's System health sees a stopped scheduler.
        Event::listen(ScheduledTaskFinished::class, fn (ScheduledTaskFinished $event) => SystemHealth::recordTask($event->task));

        // NFR-04: public donation routes, per visitor. Named limiters keep separate counters
        // (plain throttle:X,1 shares one counter for every route of a host).
        RateLimiter::for('donation-start', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('donation-thanks', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));
        RateLimiter::for('donor-links', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        // Peer-to-peer: starting a fundraising page, per supporter.
        RateLimiter::for('fundraiser-start', fn (Request $request) => Limit::perHour(10)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
        RateLimiter::for('invitation-links', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('email-verification', fn (Request $request) => Limit::perMinute(6)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
        // FR-24: the charities CSV export (Owners' emails), per Super Admin.
        RateLimiter::for('admin-export', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
        // Week 8: retrying failed jobs from /admin/health, per Super Admin.
        RateLimiter::for('admin-retry', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        // Models outside app/Models are not auto-discovered.
        Gate::policy(Tenant::class, TenantPolicy::class);

        // FR-24: the platform panel (also checked in every panel action).
        Gate::define('administer-platform', fn (User $user): bool => $user->isSuperAdmin());

        // Livewire's /livewire/update requests re-run these when the original page
        // had them, so components on a charity subdomain keep their tenant, locale
        // and access checks.
        Livewire::addPersistentMiddleware([
            ResolveTenant::class,
            SetLocale::class,
            EnsureEmailIsVerified::class,
            EnsureTenantMember::class,
            EnsureSuperAdmin::class,
        ]);
    }
}
