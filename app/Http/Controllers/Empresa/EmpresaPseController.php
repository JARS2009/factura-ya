<?php

declare(strict_types=1);

namespace App\Http\Controllers\Empresa;

use App\Http\Controllers\Controller;
use App\Http\Requests\Empresa\AltaPseRequest;
use App\Jobs\ProcesarAltaPse;
use App\Models\Empresa;
use App\Services\Facturacion\Pse\FacturaloException;
use App\Services\Facturacion\Pse\FacturaloRegistroService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class EmpresaPseController extends Controller
{
    public function __construct(private readonly FacturaloRegistroService $registro) {}

    public function registrar(Request $request, Empresa $empresa): RedirectResponse
    {
        abort_unless($request->user()->puedeGestionarEmpresa($empresa), 403);

        try {
            // Se arma con el subdominio actual; Facturalo solo admite direcciones HTTPS.
            $advertencias = $this->registro->registrarEmpresa(
                $empresa,
                route('webhooks.facturalo', [$empresa->id, 'demo']),
                route('webhooks.facturalo', [$empresa->id, 'prod']),
            );
        } catch (InvalidArgumentException|FacturaloException $e) {
            return back()->with('error', $e->getMessage());
        } catch (ConnectionException) {
            return back()->with('error', 'No se pudo conectar con Facturalo. Intenta nuevamente.');
        }

        $respuesta = back()->with('success', 'Empresa registrada en Facturalo.');

        return $advertencias === [] ? $respuesta : $respuesta->with('error', implode(' ', $advertencias));
    }

    public function alta(AltaPseRequest $request, Empresa $empresa): RedirectResponse
    {
        $datos = $request->validated();
        $fechaInicio = $datos['fecha_inicio'] ?? null;

        try {
            $configuracion = $empresa->configuracion()->firstOrCreate(['empresa_id' => $empresa->id]);
            $this->registro->iniciarAlta($configuracion, $fechaInicio);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        ProcesarAltaPse::dispatchAfterResponse($configuracion->id, $datos['sol_usuario'], $datos['sol_clave'], $fechaInicio);

        return back()->with('success', 'Alta PSE iniciada. Puede tardar hasta 3 minutos.');
    }
}
