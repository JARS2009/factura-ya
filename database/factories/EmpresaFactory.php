<?php

namespace Database\Factories;

use App\Models\Empresa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Empresa>
 */
class EmpresaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => fake()->company(),
            'razon_social' => fake()->company().' S.A.C.',
            'ruc' => fake()->unique()->numerify('20#########'),
            'direccion' => fake()->streetAddress(),
            'telefono' => fake()->numerify('9########'),
            'email' => fake()->companyEmail(),
            'moneda_principal' => 'PEN',
            'is_active' => true,
        ];
    }
}
