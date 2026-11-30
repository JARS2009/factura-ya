<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facturacion;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\Producto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Búsquedas de la pantalla de emisión. Cualquier rol que emite puede consultar estos catálogos,
 * aunque su gestión (menú Configuración) siga siendo de administradores.
 */
class BusquedaEmisionController extends Controller
{
    public function clientes(Request $request): JsonResponse
    {
        $texto = $request->string('q')->trim()->value();

        if (mb_strlen($texto) < 2) {
            return response()->json([]);
        }

        return response()->json(Cliente::query()
            ->where('is_active', true)
            ->where(fn ($query) => $query
                ->whereLike('nombre', "%{$texto}%")
                ->orWhereLike('numero_documento', "{$texto}%"))
            ->orderBy('nombre')
            ->limit(10)
            ->get(['id', 'tipo_documento', 'numero_documento', 'nombre', 'direccion']));
    }

    public function productos(Request $request): JsonResponse
    {
        $texto = $request->string('q')->trim()->value();

        return response()->json(Producto::query()
            ->where('is_active', true)
            ->when($texto !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereLike('nombre', "%{$texto}%")
                ->orWhereLike('codigo', "{$texto}%")))
            ->orderBy('nombre')
            ->limit(12)
            ->get(['id', 'codigo', 'nombre', 'unidad_medida', 'tipo_afectacion_igv', 'precio_venta', 'impuesto_bolsa', 'codigo_detraccion']));
    }
}
