<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restringe una ruta de tenant a ciertos roles: `->middleware('rol:super-admin,administrador')`.
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        abort_unless(
            in_array($request->user()?->role?->slug, $roles, true),
            403,
            'No tienes acceso a esta sección.',
        );

        return $next($request);
    }
}
