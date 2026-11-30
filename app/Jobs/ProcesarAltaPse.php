<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\ConfiguracionEmpresa;
use App\Services\Facturacion\Pse\FacturaloRegistroService;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Se ejecuta después de responder al navegador y nunca pasa por la cola,
 * así la Clave SOL no se guarda en la tabla de jobs.
 */
class ProcesarAltaPse
{
    use Dispatchable;

    public function __construct(
        private readonly int $configuracionId,
        #[\SensitiveParameter] private readonly string $usuario,
        #[\SensitiveParameter] private readonly string $clave,
        private readonly ?string $fechaInicio,
    ) {}

    public function handle(FacturaloRegistroService $registro): void
    {
        set_time_limit(230);

        $configuracion = ConfiguracionEmpresa::query()->find($this->configuracionId);

        if ($configuracion) {
            $registro->procesarAlta($configuracion, $this->usuario, $this->clave, $this->fechaInicio);
        }
    }
}
