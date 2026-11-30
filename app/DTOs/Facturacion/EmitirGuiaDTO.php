<?php

declare(strict_types=1);

namespace App\DTOs\Facturacion;

/** Guía de remisión que se pide emitir. El punto de partida y llegada son los que indique el usuario. */
final readonly class EmitirGuiaDTO
{
    /**
     * @param  array<string, mixed>  $datos  Campos ya validados del traslado.
     */
    public function __construct(
        public string $clave_emision,
        public int $serie_id,
        public ?int $comprobante_id,
        public array $datos,
    ) {}

    /** @param array<string, mixed> $data */
    public static function from(array $data): self
    {
        $transportePublico = $data['modalidad'] === '01';
        $conVehiculo = ! $transportePublico && ! ($data['vehiculo_m1l'] ?? false);
        $punto = static fn (array $p): array => [
            'ubigeo' => $p['ubigeo'],
            'direccion' => $p['direccion'],
            'cod_local' => $p['cod_local'] ?? null,
        ];

        return new self(
            clave_emision: $data['clave_emision'],
            serie_id: (int) $data['serie_id'],
            comprobante_id: isset($data['comprobante_id']) ? (int) $data['comprobante_id'] : null,
            datos: [
                'motivo' => (string) $data['motivo_traslado'],
                'descripcion_motivo' => $data['descripcion_motivo'] ?? null,
                'modalidad' => $data['modalidad'],
                'fecha_traslado' => $data['fecha_traslado'],
                'fecha_entrega' => $transportePublico ? $data['fecha_entrega'] : null,
                'peso_total' => round((float) $data['peso_total'], 3),
                'numero_bultos' => isset($data['numero_bultos']) ? (int) $data['numero_bultos'] : null,
                'partida' => $punto($data['partida']),
                'llegada' => $punto($data['llegada']),
                'destinatario' => $data['destinatario'] ?? null,
                'tercero' => $data['tercero'] ?? null,
                'transportista' => $transportePublico ? $data['transportista'] + ['numero_mtc' => null] : null,
                'vehiculo_m1l' => ! $transportePublico && (bool) ($data['vehiculo_m1l'] ?? false),
                'vehiculo_placa' => $conVehiculo ? $data['vehiculo_placa'] : null,
                'conductor' => $conVehiculo ? $data['conductor'] : null,
                'items' => array_values(array_map(static fn (array $item): array => [
                    'codigo' => $item['codigo'] ?? null,
                    'descripcion' => $item['descripcion'],
                    'unidad_medida' => $item['unidad_medida'],
                    'cantidad' => (float) $item['cantidad'],
                ], $data['items'])),
                'observaciones' => $data['observaciones'] ?? null,
            ],
        );
    }
}
