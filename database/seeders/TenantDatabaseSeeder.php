<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Seeder que se ejecuta dentro de la base de datos de cada tenant (`php artisan tenants:seed`).
 * No crea usuarios: el primero se registra al crear el tenant desde el panel central.
 */
class TenantDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
        ]);
    }
}
