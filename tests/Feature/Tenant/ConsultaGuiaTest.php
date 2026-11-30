<?php

namespace Tests\Feature\Tenant;

use App\Models\Sucursal;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TenantTestCase;

/** Autocompletado de guías con ApiPeru. Las respuestas son las de su documentación. */
class ConsultaGuiaTest extends TenantTestCase
{
    private const RUC = '20601234567';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.apiperu.url' => 'https://apiperu.test/api', 'services.apiperu.token' => 'token-de-prueba']);
        Http::preventStrayRequests();
        $this->actuarComo($this->usuario(), Sucursal::factory()->create());
    }

    private function ficha(array $cambios = []): array
    {
        return ['success' => true, 'data' => $cambios + [
            'nombre_o_razon_social' => 'CLIENTE DE PRUEBA SAC',
            'estado' => 'ACTIVO',
            'condicion' => 'HABIDO',
            'direccion_completa' => 'AV. FISCAL 100 - LIMA - LIMA - LIMA',
        ]];
    }

    private function noExiste(): array
    {
        return ['success' => false, 'code' => 'document_not_found', 'message' => 'No se encontraron resultados'];
    }

    public function test_a_company_with_several_places_returns_the_fiscal_address_and_every_branch(): void
    {
        Http::fake([
            'apiperu.test/api/ruc-sunat' => Http::response($this->ficha()),
            // La ficha de SUNAT no trae ubigeo: sale de la consulta básica.
            'apiperu.test/api/ruc' => Http::response($this->ficha(['ubigeo_sunat' => '150101'])),
            'apiperu.test/api/ruc-establecimientos-anexos' => Http::response(['success' => true, 'data' => [
                ['codigo' => '0001', 'tipo_de_establecimiento' => 'SUCURSAL', 'direccion_completa' => 'AV. LOS OLIVOS 123 - LIMA - LIMA - SAN ISIDRO', 'ubigeo_sunat' => '150131'],
                ['codigo' => '0002', 'tipo_de_establecimiento' => 'DEPOSITO', 'direccion_completa' => str_repeat('A', 200), 'ubigeo_sunat' => 'sin dato'],
            ]]),
        ]);

        $respuesta = $this->getJson('/facturacion/consultas/establecimientos/'.self::RUC)->assertOk();

        $respuesta->assertJson(['razon_social' => 'CLIENTE DE PRUEBA SAC', 'aviso' => null, 'error' => null]);
        $this->assertSame(
            [['0000', '150101'], ['0001', '150131'], ['0002', '']],
            array_map(fn (array $d): array => [$d['codigo'], $d['ubigeo']], $respuesta->json('direcciones')),
        );
        $this->assertSame(150, strlen((string) $respuesta->json('direcciones.2.direccion')));
        Http::assertSent(fn (Request $request) => $request->url() === 'https://apiperu.test/api/ruc-establecimientos-anexos'
            && $request->hasHeader('Authorization', 'Bearer token-de-prueba')
            && $request['ruc'] === self::RUC);
    }

    public function test_a_company_without_branches_only_has_its_fiscal_address(): void
    {
        Http::fake([
            'apiperu.test/api/ruc-sunat' => Http::response($this->ficha(['ubigeo_sunat' => '150101', 'condicion' => 'NO HABIDO'])),
            'apiperu.test/api/ruc-establecimientos-anexos' => Http::response($this->noExiste(), 404),
        ]);

        $this->getJson('/facturacion/consultas/establecimientos/'.self::RUC)
            ->assertJsonCount(1, 'direcciones')
            ->assertJsonPath('aviso', 'SUNAT: NO HABIDO.');

        Http::assertSentCount(2);
    }

    public function test_a_failure_listing_branches_is_reported_without_losing_the_fiscal_address(): void
    {
        Http::fake([
            'apiperu.test/api/ruc-sunat' => Http::response($this->ficha(['ubigeo_sunat' => '150101'])),
            'apiperu.test/api/ruc-establecimientos-anexos' => Http::response([], 503),
        ]);

        $this->getJson('/facturacion/consultas/establecimientos/'.self::RUC)
            ->assertJsonCount(1, 'direcciones')
            ->assertJsonPath('aviso', 'No se pudieron traer los establecimientos anexos.');
    }

    public function test_when_the_sunat_source_is_down_the_basic_lookup_answers(): void
    {
        Http::fake([
            'apiperu.test/api/ruc-sunat' => Http::response([], 503),
            'apiperu.test/api/ruc' => Http::response($this->ficha()),
        ]);

        $this->getJson('/facturacion/consultas/contribuyente/'.self::RUC)
            ->assertJson(['razon_social' => 'CLIENTE DE PRUEBA SAC', 'error' => null]);
    }

    public function test_an_unknown_ruc_spends_a_single_lookup(): void
    {
        Http::fake(['apiperu.test/api/ruc-sunat' => Http::response($this->noExiste(), 404)]);

        $this->getJson('/facturacion/consultas/establecimientos/'.self::RUC)
            ->assertJson(['direcciones' => [], 'error' => 'SUNAT no tiene ese RUC.']);

        Http::assertSentCount(1);
    }

    public function test_a_light_vehicle_is_flagged_from_its_plate(): void
    {
        Http::fake(['apiperu.test/api/placa' => Http::response(['success' => true, 'data' => [
            'placa' => 'ABC123', 'anio' => '2019', 'marca' => 'TOYOTA', 'modelo' => 'YARIS', 'categoria_mtc' => 'M1',
        ]])]);

        $this->getJson('/facturacion/consultas/placa/abc123')
            ->assertExactJson(['descripcion' => 'TOYOTA YARIS 2019', 'categoria' => 'M1', 'liviano' => true, 'error' => null]);

        Http::assertSent(fn (Request $request) => $request['placa'] === 'ABC123');
    }

    public function test_a_license_fills_the_driver(): void
    {
        Http::fake(['apiperu.test/api/licencia-conducir' => Http::response(['success' => true, 'data' => [
            'num_licencia' => 'Q44556677', 'tipo_documento' => 'DNI', 'numero_documento' => '44556677',
            'nombres' => 'JUAN CARLOS', 'apellido_paterno' => 'PEREZ', 'apellido_materno' => 'GARCIA',
        ]])]);

        $this->getJson('/facturacion/consultas/licencia/Q44556677')
            ->assertExactJson(['tipo_documento' => '1', 'numero_documento' => '44556677', 'nombres' => 'JUAN CARLOS', 'apellidos' => 'PEREZ GARCIA', 'error' => null]);

        Http::assertSent(fn (Request $request) => $request['num_licencia'] === 'Q44556677');
    }

    public function test_a_plan_without_access_explains_why_the_lookup_failed(): void
    {
        Http::fake(['apiperu.test/api/placa' => Http::response(['success' => false], 403)]);

        $this->getJson('/facturacion/consultas/placa/ABC123')
            ->assertOk()
            ->assertJsonPath('error', 'ApiPeru no permitió la consulta: revisa el token, el plan y las consultas disponibles.');
    }
}
