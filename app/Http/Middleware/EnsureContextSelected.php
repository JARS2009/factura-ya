<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EnsureContextSelected
{
    /** Rutas que no requieren contexto activo seleccionado. */
    private const EXEMPT_ROUTES = [
        'context.select',
        'context.store',
        'context.sucursales',
        'context.cambiar',
        'logout',
        'password.*',
        'verification.*',
        'two-factor.*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        $routeName = $request->route()?->getName();

        foreach (self::EXEMPT_ROUTES as $pattern) {
            if ($routeName && Str::is($pattern, $routeName)) {
                return $next($request);
            }
        }

        if (! session()->has('empresa_activa_id') || ! session()->has('sucursal_activa_id')) {
            return redirect()->route('context.select');
        }

        return $next($request);
    }
}
