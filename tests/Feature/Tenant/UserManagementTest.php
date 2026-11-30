<?php

namespace Tests\Feature\Tenant;

use App\Models\Empresa;
use App\Models\Role;
use App\Models\Sucursal;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

class UserManagementTest extends TenantTestCase
{
    /** @return array<string, array{string}> */
    public static function rolesSinAcceso(): array
    {
        return ['administrador' => [Role::ADMINISTRADOR], 'operador' => [Role::OPERADOR]];
    }

    public function test_the_super_admin_creates_a_user_who_can_sign_in_with_their_dni(): void
    {
        $rol = Role::where('slug', Role::OPERADOR)->firstOrFail();

        $this->actuarComo($this->usuario())
            ->post('/users', [
                'role_id' => $rol->id,
                'name' => 'ROSA QUISPE HUAMAN',
                'num_doc' => '45871236',
                'email' => 'rosa@acme.test',
                'password' => 'secreta-123',
            ])
            ->assertRedirect(route('users.index'));

        $this->assertSame($rol->id, User::where('num_doc', '45871236')->sole()->role_id);

        $this->post('/logout');
        $this->post('/login', ['email' => '45871236', 'password' => 'secreta-123']);
        $this->assertAuthenticatedAs(User::where('num_doc', '45871236')->sole());
    }

    public function test_a_dni_cannot_be_registered_twice(): void
    {
        $existente = $this->usuario(atributos: ['num_doc' => '45871236']);

        $this->actuarComo($existente)
            ->post('/users', [
                'role_id' => $existente->role_id,
                'name' => 'Otra persona',
                'num_doc' => '45871236',
                'email' => 'otra@acme.test',
                'password' => 'secreta-123',
            ])
            ->assertSessionHasErrors('num_doc');
    }

    #[DataProvider('rolesSinAcceso')]
    public function test_only_the_super_admin_manages_users(string $rol): void
    {
        $user = $this->usuario($rol);

        $this->actuarComo($user)->get('/users')->assertForbidden();
        $this->post('/users', ['role_id' => Role::where('slug', Role::SUPER_ADMIN)->value('id')])->assertForbidden();
        $this->post("/users/{$user->id}/assign-empresas", ['empresa_ids' => []])->assertForbidden();

        $this->assertSame(1, User::count());
    }

    public function test_the_super_admin_cannot_delete_or_deactivate_themselves(): void
    {
        $superAdmin = $this->usuario();

        $this->actuarComo($superAdmin)->delete("/users/{$superAdmin->id}")->assertSessionHas('error');
        $this->post("/users/{$superAdmin->id}/toggle-activo")->assertSessionHas('error');

        $this->assertTrue($superAdmin->fresh()->is_active);
        $this->assertNotSoftDeleted($superAdmin);
    }

    public function test_deleted_users_can_be_restored(): void
    {
        $user = $this->usuario(Role::OPERADOR);

        $this->actuarComo($this->usuario())->delete("/users/{$user->id}");
        $this->assertSoftDeleted($user);

        $this->post("/users/{$user->id}/restore");
        $this->assertNotSoftDeleted($user);
    }

    public function test_the_assignment_dialog_lists_the_active_branches_of_a_company(): void
    {
        $sucursal = Sucursal::factory()->create();
        Sucursal::factory()->create(['empresa_id' => $sucursal->empresa_id, 'is_active' => false]);
        Sucursal::factory()->create();

        $this->actuarComo($this->usuario(), $sucursal)
            ->getJson("/api/users/sucursales-by-empresa/{$sucursal->empresa_id}")
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $sucursal->id);
    }

    public function test_companies_are_assigned_to_a_user(): void
    {
        $user = $this->usuario(Role::ADMINISTRADOR);
        $empresa = Empresa::factory()->create();

        $this->actuarComo($this->usuario())
            ->post("/users/{$user->id}/assign-empresas", ['empresa_ids' => [$empresa->id]])
            ->assertRedirect(route('users.index'));

        $this->assertSame([$empresa->id], $user->empresas()->pluck('empresas.id')->all());
    }
}
