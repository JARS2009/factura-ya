<?php

namespace Database\Factories;

use App\Models\Cliente;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Cliente> */
class ClienteFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'tipo_documento' => Cliente::DOC_DNI,
            'numero_documento' => fake()->unique()->numerify('########'),
            'nombre' => fake()->name(),
        ];
    }
}
