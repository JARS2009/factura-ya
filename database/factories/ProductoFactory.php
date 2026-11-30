<?php

namespace Database\Factories;

use App\Models\Producto;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Producto> */
class ProductoFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'codigo' => fake()->unique()->bothify('P-####'),
            'nombre' => fake()->words(3, true),
            'precio_venta' => fake()->randomFloat(2, 1, 500),
        ];
    }
}
