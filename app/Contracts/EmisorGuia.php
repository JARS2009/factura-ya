<?php

declare(strict_types=1);

namespace App\Contracts;

use App\DTOs\Facturacion\ResultadoEnvio;
use App\Models\ConfiguracionEmpresa;
use App\Models\GuiaRemision;
use App\Models\Sucursal;

/** Un método de emisión de guías de remisión: certificado propio (SUNAT) o PSE. */
interface EmisorGuia
{
    /** @return array<int, string> Lo que falta configurar; vacío si se puede emitir. */
    public function faltantes(ConfiguracionEmpresa $configuracion, Sucursal $sucursal, string $entorno): array;

    /** Envía la guía o, si SUNAT ya la recibió, consulta su respuesta. */
    public function enviar(GuiaRemision $guia, ConfiguracionEmpresa $configuracion): ResultadoEnvio;
}
