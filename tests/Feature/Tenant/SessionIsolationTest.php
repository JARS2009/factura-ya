<?php

namespace Tests\Feature\Tenant;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TenantTestCase;

/**
 * Con el driver `database`, la sesión de cada tenant debe vivir en su propia base: una sesión
 * guardada en la central serviría para entrar como el usuario con el mismo id en otro dominio.
 */
class SessionIsolationTest extends TenantTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['session.driver' => 'database']);
    }

    public function test_a_tenant_session_is_stored_only_in_that_tenant(): void
    {
        $user = $this->usuario(atributos: ['num_doc' => '45871236']);

        $this->iniciarSesion();

        $this->entrarAlTenant($this->tenant);
        $this->assertSame([$user->id], DB::table('sessions')->whereNotNull('user_id')->pluck('user_id')->all());
        tenancy()->end();
        $this->assertSame(0, DB::table('sessions')->count());
    }

    public function test_a_tenant_session_cookie_does_not_open_the_central_panel(): void
    {
        $platformAdmin = tenancy()->central(fn () => User::factory()->create());
        $user = $this->usuario(atributos: ['num_doc' => '45871236']);
        $this->assertSame($platformAdmin->id, $user->id);

        $cookie = $this->iniciarSesion()->getCookie(config('session.cookie'))->getValue();
        $this->nuevaPeticion();

        $this->withCookie(config('session.cookie'), $cookie)
            ->get('http://admin.facturaya.test/admin/tenants')
            ->assertRedirectContains('/login');
    }

    private function iniciarSesion(): TestResponse
    {
        $this->nuevaPeticion();

        return $this->post('http://acme.localhost/login', ['email' => '45871236', 'password' => 'password'])
            ->assertRedirectContains('/context/select');
    }

    /** Cada petición HTTP real empieza sin tenant, sin sesión y sin usuario resueltos. */
    private function nuevaPeticion(): void
    {
        tenancy()->end();
        $this->app['auth']->forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
    }
}
