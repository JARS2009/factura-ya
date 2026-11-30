<?php

namespace Tests\Feature\Central;

use App\Models\Empresa;
use App\Models\Role;
use App\Models\Sucursal;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TenantAdministrationTest extends TestCase
{
    use RefreshDatabase;

    private const PANEL = 'http://admin.facturaya.test/admin/tenants';

    protected function tearDown(): void
    {
        tenancy()->end();
        Tenant::query()->get()->each->delete();

        parent::tearDown();
    }

    /** @return array<string, string> */
    private function datos(array $cambios = []): array
    {
        return [
            'name' => 'Comercial Andina',
            'email' => 'contacto@andina.test',
            'subdomain' => 'andina',
            'admin_num_doc' => '45871236',
            'admin_name' => 'ROSA QUISPE HUAMAN',
            'admin_email' => 'rosa@andina.test',
            'admin_password' => 'secreta-123',
            'admin_password_confirmation' => 'secreta-123',
            'expires_at' => today()->addMonth()->toDateString(),
            'max_users' => '5',
            'max_companies' => '2',
            'document_plan' => 'limited',
            'max_documents' => '100',
            ...$cambios,
        ];
    }

    public function test_guests_cannot_reach_the_panel(): void
    {
        $this->get(self::PANEL)->assertRedirectContains('/login');
    }

    public function test_the_platform_admin_sees_the_panel(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(self::PANEL)
            ->assertInertia(fn (Assert $page) => $page->component('admin/tenants/Index'));
    }

    public function test_creating_a_tenant_builds_its_database_with_a_super_admin(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(self::PANEL, $this->datos())
            ->assertSessionHasNoErrors();

        $tenant = Tenant::sole();
        $this->assertSame(['andina'], $tenant->domains->pluck('domain')->all());

        $tenant->run(function (): void {
            $user = User::with('role')->sole();
            $this->assertSame('45871236', $user->num_doc);
            $this->assertSame(Role::SUPER_ADMIN, $user->role->slug);
        });
    }

    public function test_reserved_subdomains_and_a_missing_dni_are_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(self::PANEL, $this->datos(['subdomain' => 'admin', 'admin_num_doc' => '']))
            ->assertSessionHasErrors(['subdomain', 'admin_num_doc']);

        $this->assertSame(0, Tenant::count());
    }

    public function test_editing_a_tenant_lists_its_own_users_and_companies_without_secrets(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->post(self::PANEL, $this->datos());
        $this->actingAs($admin)->post(self::PANEL, $this->datos([
            'subdomain' => 'otro',
            'admin_num_doc' => '11112222',
            'admin_email' => 'otro@otro.test',
        ]));
        $tenant = Tenant::query()->whereRelation('domains', 'domain', 'andina')->sole();
        $tenant->run(fn () => Sucursal::factory()->for(Empresa::factory()->state(['nombre' => 'Andina Norte']))->create());

        $this->actingAs($admin)
            ->get(self::PANEL."/{$tenant->id}/edit")
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/tenants/Edit')
                ->has('usuarios', 1)
                ->where('usuarios.0.num_doc', '45871236')
                ->missing('usuarios.0.password')
                ->has('roles')
                ->has('empresas', 1)
                ->where('empresas.0.nombre', 'Andina Norte')
                ->where('empresas.0.sucursales_count', 1));
    }

    public function test_platform_admin_can_create_edit_toggle_and_delete_a_tenant_user(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->post(self::PANEL, $this->datos());
        $tenant = Tenant::query()->whereRelation('domains', 'domain', 'andina')->sole();
        $roleId = $tenant->run(fn (): int => (int) Role::query()->where('slug', Role::OPERADOR)->value('id'));

        $this->actingAs($admin)
            ->post(self::PANEL."/{$tenant->id}/users", [
                'role_id' => $roleId,
                'name' => 'LUIS TORRES',
                'num_doc' => '87654321',
                'email' => 'luis@andina.test',
                'password' => 'secreta-123',
                'is_active' => true,
            ])
            ->assertRedirect(self::PANEL."/{$tenant->id}/edit")
            ->assertSessionHasNoErrors();

        $createdUserId = $tenant->run(function (): int {
            $user = User::query()->where('email', 'luis@andina.test')->sole();
            $this->assertSame('LUIS TORRES', $user->name);
            $this->assertSame('87654321', $user->num_doc);

            return $user->id;
        });

        $this->actingAs($admin)
            ->put(self::PANEL."/{$tenant->id}/users/{$createdUserId}", [
                'role_id' => $roleId,
                'name' => 'LUIS TORRES EDITADO',
                'num_doc' => '87654321',
                'email' => 'luis@andina.test',
                'password' => '',
                'is_active' => true,
            ])
            ->assertRedirect(self::PANEL."/{$tenant->id}/edit")
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->post(self::PANEL."/{$tenant->id}/users/{$createdUserId}/toggle")
            ->assertRedirect(self::PANEL."/{$tenant->id}/edit");

        $tenant->run(function () use ($createdUserId): void {
            $user = User::query()->findOrFail($createdUserId);
            $this->assertSame('LUIS TORRES EDITADO', $user->name);
            $this->assertFalse($user->is_active);
        });

        $this->actingAs($admin)
            ->delete(self::PANEL."/{$tenant->id}/users/{$createdUserId}")
            ->assertRedirect(self::PANEL."/{$tenant->id}/edit");

        $tenant->run(function () use ($createdUserId): void {
            $this->assertSoftDeleted('users', ['id' => $createdUserId]);
        });
    }

    public function test_creating_a_tenant_user_validates_duplicate_email_in_tenant(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->post(self::PANEL, $this->datos());
        $tenant = Tenant::query()->whereRelation('domains', 'domain', 'andina')->sole();
        $roleId = $tenant->run(fn (): int => (int) Role::query()->where('slug', Role::OPERADOR)->value('id'));

        $this->actingAs($admin)
            ->post(self::PANEL."/{$tenant->id}/users", [
                'role_id' => $roleId,
                'name' => 'DUPLICADO',
                'num_doc' => '99887766',
                'email' => 'rosa@andina.test',
                'password' => 'secreta-123',
                'is_active' => true,
            ])
            ->assertSessionHasErrors(['email']);
    }

    public function test_creating_a_tenant_stores_its_expiry_date_and_limits(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(self::PANEL, $this->datos(['expires_at' => today()->addMonths(2)->toDateString()]))
            ->assertSessionHasNoErrors();

        $tenant = Tenant::sole();
        $this->assertSame(today()->addMonths(2)->toDateString(), $tenant->expires_at->toDateString());
        $this->assertSame(5, $tenant->max_users);
        $this->assertSame(2, $tenant->max_companies);
    }

    public function test_a_tenant_cannot_be_created_expired_or_without_room(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(self::PANEL, $this->datos([
                'expires_at' => today()->subDay()->toDateString(),
                'max_users' => '0',
                'max_companies' => '',
            ]))
            ->assertSessionHasErrors(['expires_at', 'max_users', 'max_companies']);

        $this->assertSame(0, Tenant::count());
    }

    public function test_the_expiry_date_and_limits_can_be_edited(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->post(self::PANEL, $this->datos());
        $tenant = Tenant::sole();
        $vencimiento = today()->subDay()->toDateString();

        $this->actingAs($admin)
            ->put(self::PANEL."/{$tenant->id}", [
                'name' => 'Comercial Andina',
                'email' => 'contacto@andina.test',
                'is_active' => true,
                'expires_at' => $vencimiento,
                'max_users' => 10,
                'max_companies' => 4,
                'document_plan' => 'unlimited',
                'max_documents' => 100,
            ])
            ->assertSessionHasNoErrors();

        $tenant->refresh();
        $this->assertSame($vencimiento, $tenant->expires_at->toDateString());
        $this->assertSame(10, $tenant->max_users);
        $this->assertSame(4, $tenant->max_companies);
        $this->assertNull($tenant->max_documents);
    }

    public function test_a_limited_document_plan_needs_a_quantity(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(self::PANEL, $this->datos(['max_documents' => '']))
            ->assertSessionHasErrors(['max_documents']);

        $this->assertSame(0, Tenant::count());
    }

    public function test_the_panel_cannot_add_users_beyond_the_limit(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->post(self::PANEL, $this->datos(['max_users' => '1']));
        $tenant = Tenant::sole();
        $roleId = $tenant->run(fn (): int => (int) Role::query()->where('slug', Role::OPERADOR)->value('id'));

        $this->actingAs($admin)
            ->post(self::PANEL."/{$tenant->id}/users", [
                'role_id' => $roleId,
                'name' => 'LUIS TORRES',
                'num_doc' => '87654321',
                'email' => 'luis@andina.test',
                'password' => 'secreta-123',
                'is_active' => true,
            ])
            ->assertSessionHasErrors(['limite']);

        $this->assertSame(1, $tenant->run(fn (): int => User::query()->count()));
    }
}
