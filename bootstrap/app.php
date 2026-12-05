<?php

use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Webhooks\StripeConnectWebhookController;
use App\Http\Controllers\Webhooks\StripeWebhookController;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        using: function () {
            $central = config('tenancy.central_domain');

            // Platform: marketing, registration, Super Admin.
            Route::middleware(['web', SetLocale::class])
                ->domain($central)
                ->group(base_path('routes/web.php'));

            // Charities: {subdomain}.amanah.app
            Route::middleware(['web', ResolveTenant::class, SetLocale::class])
                ->domain('{subdomain}.'.$central)
                ->group(base_path('routes/tenant.php'));

            // Stripe webhooks: central domain only, no session or CSRF (the Stripe signature is checked).
            Route::domain($central)
                ->post('/stripe/webhook', [StripeWebhookController::class, 'handleWebhook'])
                ->name('stripe.webhook');

            // Stripe Connect webhooks (the charities' own accounts, FR-19). Same rules.
            Route::domain($central)
                ->post('/stripe/connect/webhook', StripeConnectWebhookController::class)
                ->name('stripe.connect.webhook');

            // Language switcher on any host (central or charity).
            Route::middleware('web')
                ->get('/locale/{locale}', LocaleController::class)
                ->name('locale.switch');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // NFR-04: security headers on every response (pages, files, webhooks, errors).
        $middleware->append(SecurityHeaders::class);

        // Bind the tenant before route model binding, so {invitation}, {campaign}…
        // resolve through the tenant scope instead of throwing MissingTenantException.
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolveTenant::class);

        // Login lives on the central domain; route() returns its absolute URL.
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(function (Request $request) {
            $user = $request->user();

            return $user instanceof User ? $user->homeUrl() : route('home');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // NFR-09: unhandled errors go to Sentry (does nothing while SENTRY_LARAVEL_DSN is empty).
        Integration::handles($exceptions);
    })->create();
