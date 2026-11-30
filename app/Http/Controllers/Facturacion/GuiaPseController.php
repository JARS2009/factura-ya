<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facturacion;

use App\Http\Requests\Facturacion\EmitirGuiaConPseRequest;
use App\Models\ConfiguracionEmpresa;
use App\Models\GuiaRemision;
use Illuminate\Http\RedirectResponse;

/** Guías de remisión con PSE Facturalo. */
class GuiaPseController extends GuiaBaseController
{
    public function store(EmitirGuiaConPseRequest $request): RedirectResponse
    {
        return $this->emitir($request);
    }

    public function reintentar(GuiaRemision $guia): RedirectResponse
    {
        return $this->repetirEnvio($guia, ConfiguracionEmpresa::METODO_PSE);
    }
}
