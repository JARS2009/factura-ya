<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facturacion;

use App\Http\Requests\Facturacion\EmitirConPseRequest;
use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use Illuminate\Http\RedirectResponse;

/** Emisión por el PSE Facturalo. */
class EmisionPseController extends EmisionBaseController
{
    public function store(EmitirConPseRequest $request): RedirectResponse
    {
        return $this->emitir($request);
    }

    public function reintentar(Comprobante $comprobante): RedirectResponse
    {
        return $this->repetirEnvio($comprobante, ConfiguracionEmpresa::METODO_PSE);
    }
}
