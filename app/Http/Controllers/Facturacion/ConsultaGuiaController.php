<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facturacion;

use App\Http\Controllers\Controller;
use App\Services\Sunat\ConsultaGuiaService;
use Illuminate\Http\JsonResponse;

/** Autocompletado de la guía. El formato de cada dato lo exige la ruta. */
class ConsultaGuiaController extends Controller
{
    public function __construct(private readonly ConsultaGuiaService $consultas) {}

    public function contribuyente(string $ruc): JsonResponse
    {
        return response()->json($this->consultas->contribuyente($ruc));
    }

    public function establecimientos(string $ruc): JsonResponse
    {
        return response()->json($this->consultas->establecimientos($ruc));
    }

    public function vehiculo(string $placa): JsonResponse
    {
        return response()->json($this->consultas->vehiculo($placa));
    }

    public function licencia(string $licencia): JsonResponse
    {
        return response()->json($this->consultas->licencia($licencia));
    }
}
