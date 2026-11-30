<?php

namespace App\DTOs\Empresa;

final readonly class CreateEmpresaDTO
{
    public function __construct(
        public string $nombre,
        public string $ruc,
        public ?string $razon_social = null,
        public ?string $direccion = null,
        public ?string $telefono = null,
        public ?string $email = null,
        public string $moneda_principal = 'PEN',
        public bool $is_active = true,
    ) {}

    /** @param array<string, mixed> $data */
    public static function from(array $data): self
    {
        return new self(
            nombre: $data['nombre'],
            ruc: $data['ruc'],
            razon_social: $data['razon_social'] ?? null,
            direccion: $data['direccion'] ?? null,
            telefono: $data['telefono'] ?? null,
            email: $data['email'] ?? null,
            moneda_principal: $data['moneda_principal'] ?? 'PEN',
            is_active: (bool) ($data['is_active'] ?? true),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
