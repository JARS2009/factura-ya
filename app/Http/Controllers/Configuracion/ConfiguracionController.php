<?php

namespace App\Http\Controllers\Configuracion;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\MetodoPago;
use App\Models\Producto;
use Inertia\Inertia;
use Inertia\Response;

class ConfiguracionController extends Controller
{
    /** Menú de configuración del negocio. */
    public function index(): Response
    {
        return Inertia::render('configuracion/Index', [
            'conteos' => [
                'metodosPago' => MetodoPago::query()->count(),
                'productos' => Producto::query()->count(),
                'clientes' => Cliente::query()->count(),
            ],
        ]);
    }
}
