<?php

namespace Tests\Feature\Tenant;

use App\Models\ConfiguracionEmpresa;
use App\Models\PlatformSetting;
use App\Models\Sucursal;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TenantTestCase;

class FacturacionPseTest extends TenantTestCase
{
    private Sucursal $sucursal;

    protected function setUp(): void
    {
        parent::setUp();

        // Con `npm run dev` abierto, Inertia pediría el SSR al servidor de Vite.
        config(['services.facturalo.user_token' => 'user_sk_prueba', 'inertia.ssr.enabled' => false]);
        Http::preventStrayRequests();

        $this->sucursal = Sucursal::factory()->create([
            'es_principal' => true,
            'direccion' => 'JR. LIMA 100',
            'departamento' => 'SAN MARTIN',
            'provincia' => 'SAN MARTIN',
            'distrito' => 'TARAPOTO',
            'ubigeo' => '220901',
        ]);
        $this->actuarComo($this->usuario(), $this->sucursal);
    }

    private function ruta(string $final = ''): string
    {
        return "/empresas/{$this->sucursal->empresa_id}{$final}";
    }

    /** @param array<string, mixed> $atributos */
    private function configuracion(array $atributos = []): ConfiguracionEmpresa
    {
        return ConfiguracionEmpresa::query()->updateOrCreate(
            ['empresa_id' => $this->sucursal->empresa_id],
            $atributos,
        );
    }

    public function test_the_company_menu_opens_the_active_company(): void
    {
        $this->get('/empresas')->assertRedirect($this->ruta());
    }

    public function test_pse_cannot_be_chosen_before_registering_the_company(): void
    {
        $this->post($this->ruta('/configuracion'), ['tipo_envio' => 'beta', 'metodo_emision' => 'pse'])
            ->assertSessionHasErrors('metodo_emision');

        $this->assertDatabaseMissing('configuracion_empresa', ['metodo_emision' => 'pse']);
    }

    public function test_the_account_token_saved_in_the_central_panel_registers_companies(): void
    {
        config(['services.facturalo.user_token' => null]);
        PlatformSetting::query()->create(['key' => PlatformSetting::FACTURALO_TOKEN, 'value' => 'user_sk_del_panel']);
        Http::fake(['*' => Http::response(['message' => 'No autorizado'], 401)]);

        $this->get($this->ruta())->assertInertia(fn (Assert $page) => $page->where('pse.disponible', true));
        $this->post($this->ruta('/pse/registrar'));

        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'user_sk_del_panel'));
    }

    public function test_registering_keeps_the_tokens_encrypted_and_out_of_the_page(): void
    {
        Http::fake([
            '*/establecimientos' => Http::response(['data' => ['establecimientos' => []]]),
            '*/empresas' => Http::response(['data' => ['empresa' => [
                'id' => 'emp-1',
                'claves' => ['demo' => ['token' => 'sk_test_secreto'], 'prod' => ['token' => 'sk_live_secreto']],
            ]]], 201),
        ]);

        $this->post($this->ruta('/pse/registrar'))->assertSessionHas('success');

        $this->assertSame('sk_test_secreto', $this->configuracion()->fresh()->facturalo_token_demo);
        $this->assertStringNotContainsString('secreto', (string) DB::table('configuracion_empresa')->value('facturalo_token_demo'));
        $this->get($this->ruta())->assertInertia(fn (Assert $page) => $page
            ->where('pse.registrada', true)
            ->missing('empresa.configuracion.facturalo_token_demo')
            ->missing('empresa.configuracion.facturalo_token_produccion'));
    }

    public function test_pse_works_in_testing_without_alta_but_not_in_production(): void
    {
        $this->configuracion(['facturalo_empresa_id' => 'emp-1']);

        $this->post($this->ruta('/configuracion'), ['tipo_envio' => 'beta', 'metodo_emision' => 'pse'])
            ->assertSessionHasNoErrors();
        $this->post($this->ruta('/configuracion'), ['tipo_envio' => 'produccion', 'metodo_emision' => 'pse'])
            ->assertSessionHasErrors('tipo_envio');

        $this->assertSame('beta', $this->configuracion()->fresh()->tipo_envio);
    }

    public function test_going_to_production_by_pse_enables_it_in_facturalo(): void
    {
        $this->configuracion(['facturalo_empresa_id' => 'emp-1', 'facturalo_pse_estado' => 'ya_vigente']);
        Http::fake(['*' => Http::response([])]);

        $this->post($this->ruta('/configuracion'), ['tipo_envio' => 'produccion', 'metodo_emision' => 'pse'])
            ->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH' && $request['empresa']['produccion'] === true);
        $this->assertSame('produccion', $this->configuracion()->fresh()->tipo_envio);
    }

    public function test_nothing_is_saved_if_facturalo_rejects_production(): void
    {
        $this->configuracion(['facturalo_empresa_id' => 'emp-1', 'facturalo_pse_estado' => 'ya_vigente']);
        Http::fake(['*' => Http::response(['message' => 'Sin plan activo'], 403)]);

        $this->post($this->ruta('/configuracion'), ['tipo_envio' => 'produccion', 'metodo_emision' => 'pse'])
            ->assertSessionHasErrors('metodo_emision');

        $this->assertSame('certificado', $this->configuracion()->fresh()->metodo_emision);
    }

    public function test_the_alta_pse_records_the_result_without_storing_the_sol_password(): void
    {
        $this->configuracion(['facturalo_empresa_id' => 'emp-1']);
        Http::fake(['*/alta-pse' => Http::response(['estado' => 'vinculado', 'message' => 'Listo', 'data' => ['fechaInicio' => '2030-01-15']])]);

        $this->post($this->ruta('/pse/alta'), ['sol_usuario' => 'PRINCIPAL', 'sol_clave' => 'clave-sol'])
            ->assertSessionHas('success');

        Http::assertSent(fn (Request $request) => $request['solClave'] === 'clave-sol');
        $configuracion = $this->configuracion()->fresh();
        $this->assertSame('vinculado', $configuracion->facturalo_pse_estado);
        $this->assertSame('2030-01-15', $configuracion->facturalo_pse_fecha_inicio->toDateString());
        $this->assertNull($configuracion->sol_clave);
    }

    public function test_a_validation_error_does_not_keep_the_sol_password_in_the_session(): void
    {
        $this->post($this->ruta('/pse/alta'), ['sol_usuario' => '', 'sol_clave' => 'clave-sol'])
            ->assertSessionHasErrors('sol_usuario');

        $this->assertNull(session()->getOldInput('sol_clave'));
    }

    public function test_returning_to_the_own_certificate_requires_one(): void
    {
        $this->configuracion(['facturalo_empresa_id' => 'emp-1', 'metodo_emision' => 'pse']);

        $this->post($this->ruta('/configuracion'), ['tipo_envio' => 'beta', 'metodo_emision' => 'certificado'])
            ->assertSessionHasErrors('certificado');
    }

    public function test_an_administrator_cannot_register_a_company_that_is_not_theirs(): void
    {
        [$administrador, $propia, $ajena] = $this->administradorConEmpresaAjena();

        $this->actuarComo($administrador, $propia)
            ->post("/empresas/{$ajena->empresa_id}/pse/registrar")
            ->assertForbidden();

        Http::assertNothingSent();
    }
}
