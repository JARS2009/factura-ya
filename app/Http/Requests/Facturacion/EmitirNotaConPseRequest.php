<?php

declare(strict_types=1);

namespace App\Http\Requests\Facturacion;

use App\Models\ConfiguracionEmpresa;

/** Nota emitida con PSE Facturalo. */
class EmitirNotaConPseRequest extends EmitirNotaRequest
{
    public function metodoEmision(): string
    {
        return ConfiguracionEmpresa::METODO_PSE;
    }
}
