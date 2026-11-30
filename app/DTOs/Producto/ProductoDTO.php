<?php

declare(strict_types=1);

namespace App\DTOs\Producto;

final readonly class ProductoDTO
{
    public function __construct(
        public ?string $codigo,
        public string $nombre,
        public ?string $descripcion,
        public ?string $categoria,
        public string $unidad_medida,
        public string $tipo_afectacion_igv,
        public string $precio_venta,
        public bool $is_active,
        public bool $impuesto_bolsa,
        public ?string $codigo_detraccion,
    ) {}

    /** @param array<string, mixed> $data */
    public static function from(array $data): self
    {
        return new self(
            codigo: $data['codigo'] ?? null,
            nombre: $data['nombre'],
            descripcion: $data['descripcion'] ?? null,
            categoria: $data['categoria'] ?? null,
            unidad_medida: $data['unidad_medida'],
            tipo_afectacion_igv: $data['tipo_afectacion_igv'],
            precio_venta: (string) $data['precio_venta'],
            is_active: (bool) ($data['is_active'] ?? true),
            impuesto_bolsa: (bool) ($data['impuesto_bolsa'] ?? false),
            codigo_detraccion: $data['codigo_detraccion'] ?? null,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
