<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Seeder de la base de datos central: crea el administrador del panel global
 * (dominio admin.CENTRAL_DOMAIN).
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $email = config('platform.admin.email');
        $password = config('platform.admin.password');

        if (! $password) {
            if (app()->isProduction()) {
                throw new RuntimeException('Define CENTRAL_ADMIN_PASSWORD antes de sembrar en producción.');
            }

            $password = 'password';
        }

        User::query()->firstOrCreate(
            ['email' => $email],
            ['name' => 'Administrador de la plataforma', 'password' => $password],
        );
    }
}
