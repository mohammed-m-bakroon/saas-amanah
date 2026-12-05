<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * NFR-04: browser security headers on every response.
 *
 * - nosniff: files (logos, receipts, CSV exports) are never run as another type;
 * - frames only from the same site (clickjacking on the dashboard and the donation form);
 * - the full URL (signed links!) is never sent to other sites as Referer;
 * - no camera/microphone/location access;
 * - HSTS once the site is served over HTTPS in production, for every charity subdomain too.
 *
 * No Content-Security-Policy yet: Livewire and Alpine need inline scripts and eval.
 */
class SecurityHeaders
{
    public const HSTS = 'max-age=31536000; includeSubDomains';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        ];

        if ($request->isSecure() && app()->isProduction()) {
            $headers['Strict-Transport-Security'] = self::HSTS;
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
