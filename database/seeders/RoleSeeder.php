<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Roles base de cada tenant.
 */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            [
                'name' => 'Super Administrador',
                'slug' => Role::SUPER_ADMIN,
                'description' => 'Acceso total al tenant. Gestiona empresas, sucursales y usuarios.',
                'is_system' => true,
            ],
            [
                'name' => 'Administrador',
                'slug' => Role::ADMINISTRADOR,
                'description' => 'Gestiona las empresas asignadas y sus sucursales.',
                'is_system' => true,
            ],
            [
                'name' => 'Operador',
                'slug' => Role::OPERADOR,
                'description' => 'Accede a las sucursales asignadas. No puede crear ni editar empresas ni sucursales.',
                'is_system' => true,
            ],
        ];

        foreach ($roles as $role) {
            Role::updateOrCreate(['slug' => $role['slug']], $role);
        }
    }
}
