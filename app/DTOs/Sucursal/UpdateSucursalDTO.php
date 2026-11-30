<?php

namespace App\DTOs\Sucursal;

final readonly class UpdateSucursalDTO
{
    /** Datos del emisor que viajan a SUNAT en cada comprobante */
    private const CAMPOS_SUNAT = ['ubigeo', 'departamento', 'provincia', 'distrito', 'urbanizacion', 'cod_local'];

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
        /** @var list<string> Campos de ubicación SUNAT que realmente vinieron en la petición */
        public array $ubicacion_enviada = [],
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
            ubicacion_enviada: array_values(array_intersect(self::CAMPOS_SUNAT, array_keys($data))),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $datos = get_object_vars($this);
        unset($datos['ubicacion_enviada']);

        // Una petición que no trae la ubicación SUNAT (formulario o cliente antiguo) no debe borrar la que ya existe
        foreach (self::CAMPOS_SUNAT as $campo) {
            if (! in_array($campo, $this->ubicacion_enviada, true)) {
                unset($datos[$campo]);
            }
        }

        // El código de establecimiento no admite vacío: sin dato vuelve a 0000 (domicilio fiscal)
        if (array_key_exists('cod_local', $datos) && ($datos['cod_local'] === null || $datos['cod_local'] === '')) {
            $datos['cod_local'] = '0000';
        }

        return $datos;
    }
}
