<?php

declare(strict_types=1);

namespace App\Http\Requests\Facturacion;

use App\Models\ConfiguracionEmpresa;

/** Emisión con certificado propio. */
class EmitirConCertificadoRequest extends EmitirComprobanteRequest
{
    public function metodoEmision(): string
    {
        return ConfiguracionEmpresa::METODO_CERTIFICADO;
    }
}
