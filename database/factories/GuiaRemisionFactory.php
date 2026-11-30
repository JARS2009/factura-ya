<?php

namespace Database\Factories;

use App\Models\GuiaRemision;
use App\Models\Sucursal;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Guía aceptada mínima. Para emitir de verdad en pruebas se usa el flujo de emisión.
 *
 * @extends Factory<GuiaRemision>
 */
class GuiaRemisionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $correlativo = fake()->unique()->numberBetween(1, 999999);

        return [
            'sucursal_id' => Sucursal::factory(),
            'empresa_id' => fn (array $atributos): int => (int) Sucursal::query()->whereKey($atributos['sucursal_id'])->value('empresa_id'),
            'clave_emision' => (string) Str::uuid(),
            'serie' => 'T001',
            'correlativo' => $correlativo,
            'fecha_emision' => now(),
            'fecha_traslado' => today(),
            'destinatario_tipo_documento' => '6',
            'destinatario_numero_documento' => '20000000001',
            'destinatario_nombre' => 'DESTINATARIO',
            'motivo_traslado' => '01',
            'modalidad' => '02',
            'peso_total' => 1,
            'datos_emision' => [],
            'metodo_emision' => 'certificado',
            'entorno' => 'beta',
            'estado' => 'aceptado',
            'nombre_archivo' => "20123456789-09-T001-{$correlativo}",
        ];
    }
}
