<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facturacion;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facturacion\EmitirComprobanteRequest;
use App\Http\Requests\Facturacion\EmitirNotaRequest;
use App\Models\Comprobante;
use App\Services\Facturacion\FacturacionService;
use App\Services\Facturacion\NotaService;
use Illuminate\Http\RedirectResponse;

/** Lo común a los dos métodos: el resultado vuelve a la pantalla de emisión. */
abstract class EmisionBaseController extends Controller
{
    public function __construct(
        protected readonly FacturacionService $facturacion,
        protected readonly NotaService $notas,
    ) {}

    protected function emitir(EmitirComprobanteRequest $request): RedirectResponse
    {
        $comprobante = $this->facturacion->emitir(
            $request->toDTO(),
            (int) session('sucursal_activa_id'),
            (int) $request->user()->id,
            $request->metodoEmision(),
        );

        return $this->conResultado($comprobante);
    }

    protected function emitirNota(EmitirNotaRequest $request): RedirectResponse
    {
        $nota = $this->notas->emitir(
            $request->toDTO(),
            (int) session('sucursal_activa_id'),
            (int) $request->user()->id,
            $request->metodoEmision(),
        );

        return $this->conResultado($nota);
    }

    protected function repetirEnvio(Comprobante $comprobante, string $metodo): RedirectResponse
    {
        return $this->conResultado($this->facturacion->reintentar($comprobante, $metodo));
    }

    private function conResultado(Comprobante $comprobante): RedirectResponse
    {
        return redirect()
            ->route($comprobante->esNota() ? 'facturacion.notas' : 'facturacion.emitir')
            ->with('comprobante_emitido', $comprobante->id);
    }
}
