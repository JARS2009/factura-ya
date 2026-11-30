<?php

namespace App\DTOs\Sucursal;

final readonly class CreateSucursalDTO
{
    public function __construct(
        public int $empresa_id,
        public string $codigo,
        public string $nombre,
        public ?string $direccion = null,
        public ?string $ubigeo = null,
        public ?string $departamento = null,
        public ?string $provincia = null,
        public ?string $distrito = null,
        public ?string $urbanizacion = null,
        /** Código de establecimiento anexo en SUNAT (0000 = domicilio fiscal) */
        public ?string $cod_local = null,
        public ?string $telefono = null,
        public ?string $email = null,
        public bool $es_principal = false,
        public bool $is_active = true,
    ) {}

    /** @param array<string, mixed> $data */
    public static function from(array $data): self
    {
        return new self(
            empresa_id: (int) $data['empresa_id'],
            codigo: $data['codigo'],
            nombre: $data['nombre'],
            direccion: $data['direccion'] ?? null,
            ubigeo: $data['ubigeo'] ?? null,
            departamento: $data['departamento'] ?? null,
            provincia: $data['provincia'] ?? null,
            distrito: $data['distrito'] ?? null,
            urbanizacion: $data['urbanizacion'] ?? null,
            cod_local: $data['cod_local'] ?? null,
            telefono: $data['telefono'] ?? null,
            email: $data['email'] ?? null,
            es_principal: (bool) ($data['es_principal'] ?? false),
            is_active: (bool) ($data['is_active'] ?? true),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $datos = get_object_vars($this);

        // Sin código de establecimiento se usa el de la base (0000 = domicilio fiscal)
        if ($datos['cod_local'] === null || $datos['cod_local'] === '') {
            unset($datos['cod_local']);
        }

        return $datos;
    }
}
