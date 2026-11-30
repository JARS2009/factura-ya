<?php

declare(strict_types=1);

namespace App\DTOs\Facturacion;

/** Nota de crédito o débito que se pide emitir. El cliente, la moneda y la tasa salen del comprobante afectado. */
final readonly class EmitirNotaDTO
{
    /**
     * @param  array<int, array{producto_id: int|null, codigo: string|null, descripcion: string, unidad_medida: string, cantidad: float, precio_unitario: float, descuento: float, tipo_afectacion_igv: string, gratuito: bool, impuesto_bolsa: bool}>  $items
     * @param  array<int, array{monto: float, fecha: string}>  $cuotas
     */
    public function __construct(
        public string $clave_emision,
        public string $tipo_documento,
        public int $comprobante_id,
        public int $serie_id,
        public string $fecha_emision,
        public string $motivo_codigo,
        public string $motivo_descripcion,
        public array $items,
        public array $cuotas,
        public ?string $observaciones,
    ) {}

    /** @param array<string, mixed> $data */
    public static function from(array $data): self
    {
        return new self(
            clave_emision: $data['clave_emision'],
            tipo_documento: $data['tipo_documento'],
            comprobante_id: (int) $data['comprobante_id'],
            serie_id: (int) $data['serie_id'],
            fecha_emision: $data['fecha_emision'],
            motivo_codigo: (string) $data['motivo_codigo'],
            motivo_descripcion: $data['motivo_descripcion'],
            items: array_values(array_map(static fn (array $item): array => [
                'producto_id' => isset($item['producto_id']) ? (int) $item['producto_id'] : null,
                'codigo' => $item['codigo'] ?? null,
                'descripcion' => $item['descripcion'],
                'unidad_medida' => $item['unidad_medida'],
                'cantidad' => (float) $item['cantidad'],
                'precio_unitario' => (float) $item['precio_unitario'],
                'descuento' => (float) ($item['descuento'] ?? 0),
                'tipo_afectacion_igv' => (string) $item['tipo_afectacion_igv'],
                'gratuito' => (bool) ($item['gratuito'] ?? false),
                'impuesto_bolsa' => (bool) ($item['impuesto_bolsa'] ?? false),
            ], $data['items'] ?? [])),
            cuotas: array_values(array_map(
                static fn (array $cuota): array => ['monto' => round((float) $cuota['monto'], 2), 'fecha' => $cuota['fecha']],
                $data['cuotas'] ?? [],
            )),
            observaciones: $data['observaciones'] ?? null,
        );
    }
}
