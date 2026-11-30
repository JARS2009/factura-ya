<?php

declare(strict_types=1);

namespace App\Http\Requests\Facturacion;

use App\Models\ConfiguracionEmpresa;

/** Nota emitida con certificado propio. */
class EmitirNotaConCertificadoRequest extends EmitirNotaRequest
{
    public function metodoEmision(): string
    {
        return ConfiguracionEmpresa::METODO_CERTIFICADO;
    }
}
