<?php

namespace Database\Factories;

use App\Models\Comprobante;
use App\Models\ComprobanteDetalle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ComprobanteDetalle>
 */
class ComprobanteDetalleFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'comprobante_id' => Comprobante::factory(),
            'descripcion' => fake()->words(3, true),
            'unidad_medida' => 'NIU',
            'cantidad' => 1,
            'precio_unitario' => 118,
            'tipo_afectacion_igv' => '10',
            'mto_valor_venta' => 100,
            'mto_igv' => 18,
            'total' => 118,
        ];
    }
}
