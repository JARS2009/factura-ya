<?php

declare(strict_types=1);

namespace App\DTOs\MetodoPago;

final readonly class MetodoPagoDTO
{
    public function __construct(
        public string $nombre,
        public string $tipo,
        public bool $requiere_referencia,
        public bool $requiere_comprobante_electronico,
        public bool $is_active,
    ) {}

    /** @param array<string, mixed> $data */
    public static function from(array $data): self
    {
        return new self(
            nombre: $data['nombre'],
            tipo: $data['tipo'],
            requiere_referencia: (bool) ($data['requiere_referencia'] ?? false),
            requiere_comprobante_electronico: (bool) ($data['requiere_comprobante_electronico'] ?? false),
            is_active: (bool) ($data['is_active'] ?? true),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
