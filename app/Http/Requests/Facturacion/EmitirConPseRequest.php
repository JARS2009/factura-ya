<?php

declare(strict_types=1);

namespace App\Http\Requests\Facturacion;

use App\Models\ConfiguracionEmpresa;

/** Emisión con PSE Facturalo. */
class EmitirConPseRequest extends EmitirComprobanteRequest
{
    public function metodoEmision(): string
    {
        return ConfiguracionEmpresa::METODO_PSE;
    }
}
