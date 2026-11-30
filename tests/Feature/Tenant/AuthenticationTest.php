<?php

namespace Tests\Feature\Tenant;

use App\Models\Empresa;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

class AuthenticationTest extends TenantTestCase
{
    /** @return array<string, array{string}> */
    public static function identificadores(): array
    {
        return ['DNI' => ['45871236'], 'correo' => ['rosa@acme.test'], 'correo en mayúsculas' => ['ROSA@acme.test']];
    }

    #[DataProvider('identificadores')]
    public function test_a_user_signs_in_with_dni_or_email(string $login): void
    {
        $user = $this->usuario(Role::OPERADOR, ['num_doc' => '45871236', 'email' => 'rosa@acme.test']);

        $response = $this->post('/login', ['email' => $login, 'password' => 'password']);

        $response->assertRedirect(route('context.select'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_wrong_password_is_rejected(): void
    {
        $this->usuario(atributos: ['num_doc' => '45871236']);

        $response = $this->post('/login', ['email' => '45871236', 'password' => 'incorrecta']);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_an_inactive_user_cannot_sign_in(): void
    {
        $this->usuario(atributos: ['num_doc' => '45871236', 'is_active' => false]);

        $response = $this->post('/login', ['email' => '45871236', 'password' => 'password']);

        $response->assertSessionHasErrors(['email' => 'El usuario se encuentra inactivo en el sistema.']);
        $this->assertGuest();
    }

    public function test_a_user_of_one_tenant_cannot_sign_in_to_another(): void
    {
        $this->usuario(atributos: ['num_doc' => '45871236']);
        $this->entrarAlTenant($this->crearTenant('beta'));

        $response = $this->post('/login', ['email' => '45871236', 'password' => 'password']);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_a_suspended_tenant_is_blocked(): void
    {
        tenancy()->end();
        $this->tenant->update(['is_active' => false]);

        $this->get('/login')->assertForbidden();
    }

    /** @return array<string, array{string}> */
    public static function rutasSinTenant(): array
    {
        return ['ruta universal' => ['/login'], 'ruta de tenant' => ['/dashboard']];
    }

    #[DataProvider('rutasSinTenant')]
    public function test_an_unknown_subdomain_is_not_found(string $ruta): void
    {
        tenancy()->end();

        $this->get('http://nadie.localhost'.$ruta)->assertNotFound();
    }

    public function test_the_password_reset_link_points_to_the_tenant_subdomain(): void
    {
        Notification::fake();
        $user = $this->usuario(atributos: ['email' => 'rosa@acme.test']);

        $this->post('/forgot-password', ['email' => 'rosa@acme.test'])->assertSessionHasNoErrors();

        Notification::assertSentTo($user, ResetPassword::class, fn (ResetPassword $notification) => str_starts_with(
            $notification->toMail($user)->actionUrl,
            'http://acme.localhost/reset-password/',
        ));
    }

    public function test_public_registration_is_not_available(): void
    {
        $this->post('/register', [
            'name' => 'Intruso',
            'email' => 'intruso@acme.test',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();

        $this->assertSame(0, User::count());
    }

    public function test_a_guest_sees_the_logo_of_the_first_company_on_the_login_screen(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('empresas/logos/primera.png', 'imagen');
        Empresa::factory()->create(['nombre' => 'Primera', 'logo' => 'empresas/logos/primera.png']);
        Empresa::factory()->create(['nombre' => 'Segunda', 'logo' => 'empresas/logos/segunda.png']);
        $logoUrl = '/tenant-media/empresas/logos/primera.png/file';

        $response = $this->get('/login');

        $response->assertInertia(fn (Assert $page) => $page
            ->where('empresaAcceso', ['nombre' => 'Primera', 'logo_url' => $logoUrl]));
        $this->get($logoUrl)->assertOk();
    }

    public function test_the_login_screen_has_no_company_logo_when_the_first_company_has_none(): void
    {
        Empresa::factory()->create(['logo' => null]);
        Empresa::factory()->create(['logo' => 'empresas/logos/segunda.png']);

        $response = $this->get('/login');

        $response->assertInertia(fn (Assert $page) => $page->where('empresaAcceso', null));
    }
}
