<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bloquea los tenants desactivados desde el panel central. En dominios centrales no hace nada.
 */
class EnsureTenantIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(
            tenancy()->initialized && ! tenant('is_active'),
            403,
            'Esta cuenta se encuentra suspendida.',
        );

        return $next($request);
    }
}
