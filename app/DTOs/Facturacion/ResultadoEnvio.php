<?php

declare(strict_types=1);

namespace App\DTOs\Facturacion;

use App\Models\Comprobante;

/** Respuesta de SUNAT o del PSE en un mismo formato. `pendiente`: todavía no hay una respuesta definitiva. */
final readonly class ResultadoEnvio
{
    /** @param array<int, string> $notas */
    private function __construct(
        public string $estado,
        public ?string $codigo,
        public string $mensaje,
        public array $notas = [],
        public ?string $xml = null,
        public ?string $cdrZip = null,
        public ?string $hash = null,
        public ?string $facturaloDocumentoId = null,
        /** Guías: SUNAT responde primero con un ticket que luego se consulta. */
        public ?string $ticket = null,
        public ?string $contenidoQr = null,
    ) {}

    /** @param array<int, string> $notas */
    public static function aceptado(?string $codigo, string $mensaje, array $notas = [], ?string $xml = null, ?string $cdrZip = null, ?string $hash = null, ?string $facturaloDocumentoId = null, ?string $ticket = null, ?string $contenidoQr = null): self
    {
        return new self(Comprobante::ESTADO_ACEPTADO, $codigo, $mensaje, $notas, $xml, $cdrZip, $hash, $facturaloDocumentoId, $ticket, $contenidoQr);
    }

    /** @param array<int, string> $notas */
    public static function rechazado(?string $codigo, string $mensaje, array $notas = [], ?string $xml = null, ?string $cdrZip = null, ?string $hash = null, ?string $facturaloDocumentoId = null, ?string $ticket = null): self
    {
        return new self(Comprobante::ESTADO_RECHAZADO, $codigo, $mensaje, $notas, $xml, $cdrZip, $hash, $facturaloDocumentoId, $ticket);
    }

    public static function pendiente(?string $codigo, string $mensaje, ?string $xml = null, ?string $hash = null, ?string $facturaloDocumentoId = null, ?string $ticket = null): self
    {
        return new self(Comprobante::ESTADO_PENDIENTE, $codigo, $mensaje, [], $xml, null, $hash, $facturaloDocumentoId, $ticket);
    }
}
