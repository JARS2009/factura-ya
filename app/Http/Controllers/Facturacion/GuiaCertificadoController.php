<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facturacion;

use App\Http\Requests\Facturacion\EmitirGuiaConCertificadoRequest;
use App\Models\ConfiguracionEmpresa;
use App\Models\GuiaRemision;
use Illuminate\Http\RedirectResponse;

/** Guías de remisión con certificado propio. */
class GuiaCertificadoController extends GuiaBaseController
{
    public function store(EmitirGuiaConCertificadoRequest $request): RedirectResponse
    {
        return $this->emitir($request);
    }

    public function reintentar(GuiaRemision $guia): RedirectResponse
    {
        return $this->repetirEnvio($guia, ConfiguracionEmpresa::METODO_CERTIFICADO);
    }
}
