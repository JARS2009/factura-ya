<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Contracts\BelongsToSucursal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware que verifica que los modelos resueltos por Route Model Binding
 * pertenecen a la sucursal activa del entorno de trabajo.
 *
 * Funciona automáticamente: itera los parámetros de la ruta y, para cada
 * modelo que implemente BelongsToSucursal, compara su sucursal con la sesión.
 *
 * Uso en rutas:
 *   ->middleware('sucursal.owns')           // Verifica todos los modelos BelongsToSucursal
 *   ->middleware('sucursal.owns:almacen')   // Verifica solo el parámetro 'almacen'
 *
 * @see BelongsToSucursal
 */
class EnsureBelongsToActiveSucursal
{
    public function handle(Request $request, Closure $next, string ...$paramNames): Response
    {
        $sucursalId = (int) session('sucursal_activa_id');

        if ($sucursalId === 0) {
            return $next($request);
        }

        $routeParams = $request->route()?->parameters() ?? [];

        // Si se especificaron nombres de parámetros, verificar solo esos
        // Si no, verificar todos los modelos que implementen la interfaz
        $paramsToCheck = ! empty($paramNames)
            ? array_intersect_key($routeParams, array_flip($paramNames))
            : $routeParams;

        foreach ($paramsToCheck as $param) {
            if ($param instanceof BelongsToSucursal) {
                if ($param->getOwnerSucursalId() !== $sucursalId) {
                    abort(403, 'Esta entidad no pertenece a la sucursal activa.');
                }
            }
        }

        return $next($request);
    }
}
