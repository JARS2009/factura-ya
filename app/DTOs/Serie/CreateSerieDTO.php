<?php

declare(strict_types=1);

namespace App\DTOs\Serie;

final readonly class CreateSerieDTO
{
    public function __construct(
        public string $tipo_documento,
        public string $codigo_serie,
        public int $numero_actual = 1,
        public string $estado = 'activo',
        public bool $imprimir_automatico = true,
    ) {}

    /** @param array<string, mixed> $data */
    public static function from(array $data): self
    {
        return new self(
            tipo_documento: (string) $data['tipo_documento'],
            codigo_serie: strtoupper((string) $data['codigo_serie']),
            numero_actual: (int) ($data['numero_actual'] ?? 1),
            estado: (string) ($data['estado'] ?? 'activo'),
            imprimir_automatico: (bool) ($data['imprimir_automatico'] ?? true),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
