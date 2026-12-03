<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * FR-24: the platform panel exists only for Super Admins; everyone else gets a 404, so the
 * panel's URLs give nothing away. Also replayed on Livewire updates (persistent middleware).
 */
class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->isSuperAdmin(), 404);

        return $next($request);
    }
}
