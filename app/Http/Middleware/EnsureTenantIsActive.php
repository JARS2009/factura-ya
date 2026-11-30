<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bloquea los tenants desactivados desde el panel central o con la suscripción vencida. En dominios centrales no hace nada.
 */
class EnsureTenantIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        // Las respuestas de comprobantes ya enviados se reciben aunque la cuenta esté bloqueada.
        if ($request->is('webhooks/facturalo/*')) {
            return $next($request);
        }

        abort_if(
            tenancy()->initialized && ! tenant('is_active'),
            403,
            'Esta cuenta se encuentra suspendida.',
        );

        $tenant = tenancy()->initialized ? tenant() : null;

        if ($tenant instanceof Tenant && $tenant->estaVencido()) {
            abort(403, "La suscripción de esta cuenta venció el {$tenant->expires_at?->format('d/m/Y')}. Contacta a tu proveedor.");
        }

        return $next($request);
    }
}
