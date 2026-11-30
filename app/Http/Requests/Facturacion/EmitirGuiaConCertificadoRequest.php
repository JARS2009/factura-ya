<?php

declare(strict_types=1);

namespace App\Http\Requests\Facturacion;

use App\Models\ConfiguracionEmpresa;

/** Guía emitida con certificado propio. */
class EmitirGuiaConCertificadoRequest extends EmitirGuiaRequest
{
    public function metodoEmision(): string
    {
        return ConfiguracionEmpresa::METODO_CERTIFICADO;
    }
}
