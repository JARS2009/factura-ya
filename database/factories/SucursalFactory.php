<?php

namespace Database\Factories;

use App\Models\Empresa;
use App\Models\Sucursal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sucursal>
 */
class SucursalFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'codigo' => fake()->unique()->numerify('####'),
            'nombre' => 'Sucursal '.fake()->city(),
            'direccion' => fake()->streetAddress(),
            'telefono' => fake()->numerify('9########'),
            'email' => fake()->safeEmail(),
            'es_principal' => false,
            'is_active' => true,
        ];
    }
}
