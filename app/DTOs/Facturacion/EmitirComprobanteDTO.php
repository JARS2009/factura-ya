<?php

declare(strict_types=1);

namespace App\DTOs\Facturacion;

/** Lo que el usuario pide emitir. La sucursal sale de la sesión y los totales se calculan en el servidor. */
final readonly class EmitirComprobanteDTO
{
    /**
     * @param  array{tipo_documento: string, numero_documento: string|null, nombre: string|null, direccion: string|null}  $cliente
     * @param  array<int, array{producto_id: int|null, codigo: string|null, descripcion: string, unidad_medida: string, cantidad: float, precio_unitario: float, descuento: float, tipo_afectacion_igv: string, gratuito: bool, impuesto_bolsa: bool}>  $items
     * @param  array<int, array{monto: float, fecha: string}>  $cuotas
     * @param  array{codigo: string, medio_pago: string, cuenta: string, porcentaje: float}|null  $detraccion
     */
    public function __construct(
        public string $clave_emision,
        public string $tipo_documento,
        public int $serie_id,
        public string $fecha_emision,
        public string $moneda,
        public ?float $tipo_cambio,
        public string $forma_pago,
        public array $cuotas,
        public ?int $metodo_pago_id,
        public ?string $referencia_pago,
        public array $cliente,
        public array $items,
        public float $descuento_global,
        public ?array $detraccion,
        public ?string $observaciones,
        public ?string $orden_compra,
    ) {}

    /** @param array<string, mixed> $data */
    public static function from(array $data): self
    {
        $esCredito = $data['forma_pago'] === 'credito';

        return new self(
            clave_emision: $data['clave_emision'],
            tipo_documento: $data['tipo_documento'],
            serie_id: (int) $data['serie_id'],
            fecha_emision: $data['fecha_emision'],
            moneda: $data['moneda'],
            tipo_cambio: $data['moneda'] === 'USD' ? (float) $data['tipo_cambio'] : null,
            forma_pago: $data['forma_pago'],
            cuotas: $esCredito ? array_values(array_map(
                static fn (array $cuota): array => ['monto' => round((float) $cuota['monto'], 2), 'fecha' => $cuota['fecha']],
                $data['cuotas'] ?? [],
            )) : [],
            metodo_pago_id: ! $esCredito && isset($data['metodo_pago_id']) ? (int) $data['metodo_pago_id'] : null,
            referencia_pago: $esCredito ? null : ($data['referencia_pago'] ?? null),
            cliente: [
                'tipo_documento' => (string) $data['cliente']['tipo_documento'],
                'numero_documento' => $data['cliente']['numero_documento'] ?? null,
                'nombre' => $data['cliente']['nombre'] ?? null,
                'direccion' => $data['cliente']['direccion'] ?? null,
            ],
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
            ], $data['items'])),
            descuento_global: round((float) ($data['descuento_global'] ?? 0), 2),
            detraccion: isset($data['detraccion']['codigo']) ? [
                'codigo' => (string) $data['detraccion']['codigo'],
                'medio_pago' => (string) $data['detraccion']['medio_pago'],
                'cuenta' => (string) $data['detraccion']['cuenta'],
                'porcentaje' => (float) $data['detraccion']['porcentaje'],
            ] : null,
            observaciones: $data['observaciones'] ?? null,
            orden_compra: $data['orden_compra'] ?? null,
        );
    }
}
