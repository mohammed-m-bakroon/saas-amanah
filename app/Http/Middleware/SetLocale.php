<?php

namespace App\Http\Middleware;

use App\Domain\Tenancy\TenantManager;
use App\Support\Locale;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * NFR-07: picks the UI language for the request.
 * Order: explicit choice (session), user preference, charity default, app default.
 * Runs after ResolveTenant on tenant routes.
 */
class SetLocale
{
    public function __construct(private readonly TenantManager $tenants) {}

    public function handle(Request $request, Closure $next): Response
    {
        $candidates = [
            $request->hasSession() ? $request->session()->get('locale') : null,
            $request->user()?->locale,
            $this->tenants->current()?->locale(),
        ];

        foreach ($candidates as $locale) {
            if (Locale::isSupported($locale)) {
                app()->setLocale($locale);
                break;
            }
        }

        return $next($request);
    }
}
