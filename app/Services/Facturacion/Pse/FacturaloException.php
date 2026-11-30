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
}
