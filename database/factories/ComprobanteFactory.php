<?php

namespace Database\Factories;

use App\Models\Comprobante;
use App\Models\Sucursal;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Boleta aceptada mínima. Para emitir de verdad en pruebas se usa el flujo de emisión.
 *
 * @extends Factory<Comprobante>
 */
class ComprobanteFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $correlativo = fake()->unique()->numberBetween(1, 999999);

        return [
            'sucursal_id' => Sucursal::factory(),
            'empresa_id' => fn (array $atributos): int => (int) Sucursal::query()->whereKey($atributos['sucursal_id'])->value('empresa_id'),
            'clave_emision' => (string) Str::uuid(),
            'tipo_documento' => Comprobante::TIPO_BOLETA,
            'serie' => 'B001',
            'correlativo' => $correlativo,
            'fecha_emision' => now(),
            'cliente_tipo_documento' => '1',
            'cliente_numero_documento' => '00000000',
            'cliente_nombre' => 'CLIENTES VARIOS',
            'mto_imp_venta' => 118,
            'datos_emision' => [],
            'metodo_emision' => 'certificado',
            'entorno' => 'beta',
            'estado' => Comprobante::ESTADO_ACEPTADO,
            'nombre_archivo' => "20123456789-03-B001-{$correlativo}",
        ];
    }

    public function pendiente(): static
    {
        return $this->state(['estado' => Comprobante::ESTADO_PENDIENTE]);
    }
}
