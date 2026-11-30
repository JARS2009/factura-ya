<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facturacion;

use App\Http\Requests\Facturacion\EmitirConCertificadoRequest;
use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use Illuminate\Http\RedirectResponse;

/** Emisión con certificado propio (Greenter, directo a SUNAT). */
class EmisionCertificadoController extends EmisionBaseController
{
    public function store(EmitirConCertificadoRequest $request): RedirectResponse
    {
        return $this->emitir($request);
    }

    public function reintentar(Comprobante $comprobante): RedirectResponse
    {
        return $this->repetirEnvio($comprobante, ConfiguracionEmpresa::METODO_CERTIFICADO);
    }
}
