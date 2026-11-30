<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware GLOBAL: inicializa el tenant en cualquier host que no sea central.
 *
 * Tiene que ejecutarse antes del enrutamiento. Laravel instancia el controlador (para leer sus
 * middlewares) antes de correr los middlewares de la ruta, y los controladores de Fortify inyectan
 * el guard: si el tenant se inicializara en la ruta, la sesión se guardaría en la base central y
 * valdría para el usuario con el mismo id en otro dominio.
 */
class InitializeTenancyForTenantHosts
{
    public function __construct(
        private readonly InitializeTenancyBySubdomain $initializeTenancy,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->getHost(), config('tenancy.central_domains'), true) || $request->is('up')) {
            return $next($request);
        }

        return $this->initializeTenancy->handle($request, $next);
    }
}
