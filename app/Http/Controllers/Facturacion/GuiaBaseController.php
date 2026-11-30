<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facturacion;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facturacion\EmitirGuiaRequest;
use App\Models\GuiaRemision;
use App\Services\Facturacion\GuiaRemisionService;
use Illuminate\Http\RedirectResponse;

/** Lo común a los dos métodos de emisión de guías. */
abstract class GuiaBaseController extends Controller
{
    public function __construct(protected readonly GuiaRemisionService $guias) {}

    protected function emitir(EmitirGuiaRequest $request): RedirectResponse
    {
        $guia = $this->guias->emitir(
            $request->toDTO(),
            (int) session('sucursal_activa_id'),
            (int) $request->user()->id,
            $request->metodoEmision(),
        );

        return redirect()->route('facturacion.guias')->with('guia_emitida', $guia->id);
    }

    protected function repetirEnvio(GuiaRemision $guia, string $metodo): RedirectResponse
    {
        $this->guias->reintentar($guia, $metodo);

        return redirect()->back(fallback: route('facturacion.guias'))->with('guia_emitida', $guia->id);
    }
}
