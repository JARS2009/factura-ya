<?php

namespace Tests;

use App\Models\Empresa;
use App\Models\Role;
use App\Models\Sucursal;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Base para pruebas dentro de un tenant. Cada prueba crea un tenant real con su propia base
 * de datos (un archivo SQLite en database/) y lo elimina al terminar.
 * Las peticiones relativas se hacen contra http://acme.localhost.
 */
abstract class TenantTestCase extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->crearTenant('acme');

        $this->entrarAlTenant($this->tenant);
    }

    protected function tearDown(): void
    {
        tenancy()->end();
        Tenant::query()->get()->each(function (Tenant $tenant): void {
            File::deleteDirectory(storage_path('tenant'.$tenant->id));
            $tenant->delete();
        });

        parent::tearDown();
    }

    protected function crearTenant(string $subdominio): Tenant
    {
        $tenant = Tenant::create([
            'id' => (string) Str::uuid(),
            'name' => Str::title($subdominio),
            'email' => "contacto@{$subdominio}.test",
            'is_active' => true,
        ]);
        $tenant->domains()->create(['domain' => $subdominio]);
        $tenant->run(fn () => $this->seed(RoleSeeder::class));

        return $tenant;
    }

    protected function entrarAlTenant(Tenant $tenant): void
    {
        tenancy()->initialize($tenant);
        URL::forceRootUrl('http://'.$tenant->domains()->value('domain').'.localhost');
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    protected function usuario(string $rol = Role::SUPER_ADMIN, array $atributos = []): User
    {
        return User::factory()->conRol($rol)->create($atributos);
    }

    /** Autentica al usuario con una empresa y sucursal activas. */
    protected function actuarComo(User $user, ?Sucursal $sucursal = null): static
    {
        $sucursal ??= Sucursal::factory()->create();

        return $this->actingAs($user)->withSession([
            'empresa_activa_id' => $sucursal->empresa_id,
            'sucursal_activa_id' => $sucursal->id,
        ]);
    }

    /**
     * Administrador con una empresa asignada y otra empresa ajena, cada una con una sucursal.
     *
     * @return array{User, Sucursal, Sucursal}
     */
    protected function administradorConEmpresaAjena(): array
    {
        $propia = Sucursal::factory()->create();
        $ajena = Sucursal::factory()->create();
        $administrador = $this->usuario(Role::ADMINISTRADOR);
        $administrador->empresas()->attach(Empresa::findOrFail($propia->empresa_id));

        return [$administrador, $propia, $ajena];
    }
}
