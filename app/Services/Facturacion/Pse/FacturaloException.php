<?php

declare(strict_types=1);

namespace App\Services\Facturacion\Pse;

use RuntimeException;

class FacturaloException extends RuntimeException
{
    /** @param array<string, mixed> $respuesta */
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly array $respuesta = [],
    ) {
        parent::__construct($message, $status);
    }

    /** True si el fallo pudo ocurrir después de que Facturalo registrara la operación. */
    public function resultadoIncierto(): bool
    {
        return $this->status === 0 || $this->status === 429 || $this->status >= 500;
    }
}
