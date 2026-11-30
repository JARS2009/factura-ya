<?php

declare(strict_types=1);

namespace App\Contracts;

use App\DTOs\Facturacion\ResultadoEnvio;
use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use App\Models\Sucursal;

/** Un método de emisión: certificado propio (SUNAT) o PSE. */
interface EmisorComprobante
{
    /**
     * Se llama antes de reservar el correlativo: lo que falte configurar no gasta números ni cupo.
     *
     * @return array<int, string> Lo que falta; vacío si se puede emitir.
     */
    public function faltantes(ConfiguracionEmpresa $configuracion, Sucursal $sucursal, string $entorno): array;

    /** Envía (o reenvía) el comprobante ya registrado. Repetirlo no debe duplicar el documento. */
    public function enviar(Comprobante $comprobante, ConfiguracionEmpresa $configuracion): ResultadoEnvio;
}
