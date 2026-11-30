<?php

declare(strict_types=1);

namespace App\DTOs\Cliente;

final readonly class ClienteDTO
{
    public function __construct(
        public string $tipo_documento,
        public ?string $numero_documento,
        public string $nombre,
        public ?string $direccion,
        public ?string $telefono,
        public ?string $email,
        public bool $is_active,
    ) {}

    /** @param array<string, mixed> $data */
    public static function from(array $data): self
    {
        return new self(
            tipo_documento: $data['tipo_documento'],
            numero_documento: $data['numero_documento'] ?? null,
            nombre: $data['nombre'],
            direccion: $data['direccion'] ?? null,
            telefono: $data['telefono'] ?? null,
            email: $data['email'] ?? null,
            is_active: (bool) ($data['is_active'] ?? true),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
