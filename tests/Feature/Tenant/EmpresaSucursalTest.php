<?php

namespace Tests\Feature\Tenant;

use App\Http\Middleware\EnsureBelongsToActiveSucursal;
use App\Models\Empresa;
use App\Models\Role;
use App\Models\Serie;
use App\Models\Sucursal;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TenantTestCase;

class EmpresaSucursalTest extends TenantTestCase
{
    public function test_creating_a_company_also_creates_its_main_branch_and_settings(): void
    {
        $this->actingAs($this->usuario())
            ->post('/empresas', ['nombre' => 'Comercial Andina', 'ruc' => '20123456789'])
            ->assertRedirect(route('context.select'))
            ->assertSessionHasNoErrors();

        $empresa = Empresa::where('ruc', '20123456789')->sole();
        $this->assertTrue($empresa->sucursales()->sole()->es_principal);
        $this->assertSame('18.00', $empresa->configuracion->igv);
    }

    public function test_an_operator_cannot_create_or_edit_companies_and_branches(): void
    {
        $sucursal = Sucursal::factory()->create();
        $operador = $this->usuario(Role::OPERADOR);
        $operador->sucursales()->attach($sucursal);

        $this->actuarComo($operador, $sucursal)->get('/empresas')->assertForbidden();
        $this->post('/empresas', ['nombre' => 'X', 'ruc' => '20999999999'])->assertForbidden();
        $this->post('/sucursales', ['empresa_id' => $sucursal->empresa_id, 'codigo' => '0009', 'nombre' => 'X'])->assertForbidden();
        $this->delete("/empresas/{$sucursal->empresa_id}")->assertForbidden();
    }

    public function test_an_administrator_manages_only_assigned_companies(): void
    {
        [$administrador, $propia, $ajena] = $this->administradorConEmpresaAjena();

        $this->actuarComo($administrador, $propia)
            ->get("/empresas/{$propia->empresa_id}")
            ->assertInertia(fn (Assert $page) => $page->component('empresas/Show'));
        $this->post('/sucursales', ['empresa_id' => $propia->empresa_id, 'codigo' => '0009', 'nombre' => 'Anexo'])
            ->assertSessionHasNoErrors();

        $this->get("/empresas/{$ajena->empresa_id}")->assertForbidden();
        $this->put("/empresas/{$ajena->empresa_id}", ['nombre' => 'Tomada', 'ruc' => '20111111111'])->assertForbidden();
        $this->post("/empresas/{$ajena->empresa_id}/configuracion", ['tipo_envio' => 'beta'])->assertForbidden();
        $this->post('/sucursales', ['empresa_id' => $ajena->empresa_id, 'codigo' => '0009', 'nombre' => 'Anexo'])->assertForbidden();
        $this->post("/sucursales/{$ajena->id}/toggle-activo")->assertForbidden();
        $this->getJson("/sucursales/{$ajena->id}/series")->assertForbidden();

        $this->assertTrue($ajena->fresh()->is_active);
    }

    public function test_sunat_credentials_are_stored_encrypted_and_never_sent_to_the_browser(): void
    {
        $sucursal = Sucursal::factory()->create();

        $this->actuarComo($this->usuario(), $sucursal)
            ->post("/empresas/{$sucursal->empresa_id}/configuracion", [
                'tipo_envio' => 'beta',
                'sol_usuario' => 'MODDATOS',
                'sol_clave' => 'clave-sol-de-prueba',
            ])
            ->assertSessionHasNoErrors();

        $configuracion = $sucursal->empresa->configuracion()->sole();
        $this->assertSame('clave-sol-de-prueba', $configuracion->sol_clave);
        $this->assertNotSame('clave-sol-de-prueba', $configuracion->getRawOriginal('sol_clave'));

        $this->get("/empresas/{$sucursal->empresa_id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('empresa.configuracion.has_sol_clave', true)
                ->missing('empresa.configuracion.sol_clave'));
    }

    public function test_an_uploaded_logo_is_served_from_the_tenant_storage(): void
    {
        Storage::fake('public');
        $sucursal = Sucursal::factory()->create();

        $this->actuarComo($this->usuario(), $sucursal)
            ->post("/empresas/{$sucursal->empresa_id}/update-logo", ['logo' => UploadedFile::fake()->image('logo.png')])
            ->assertSessionHasNoErrors();

        $logoUrl = $sucursal->empresa->fresh()->logo_url;
        $this->assertStringStartsWith('/tenant-media/empresas/logos/', $logoUrl);
        $this->get($logoUrl)->assertOk();
    }

    public function test_the_ruc_lookup_reports_a_deleted_company_so_it_can_be_restored(): void
    {
        Http::preventStrayRequests();
        config(['services.apiperu.token' => '']);
        $empresa = Empresa::factory()->create(['ruc' => '20123456789']);
        $empresa->delete();

        $this->actingAs($this->usuario())
            ->getJson('/api/ruc/20123456789')
            ->assertJsonPath('empresa_local.id', $empresa->id)
            ->assertJsonPath('empresa_local.estado', 'eliminada');
    }

    public function test_a_branch_code_is_unique_within_its_company_only(): void
    {
        $sucursal = Sucursal::factory()->create(['codigo' => '0001']);
        $otra = Empresa::factory()->create();

        $this->actuarComo($this->usuario(), $sucursal)
            ->post('/sucursales', ['empresa_id' => $sucursal->empresa_id, 'codigo' => '0001', 'nombre' => 'Repetida'])
            ->assertSessionHasErrors('codigo');
        $this->post('/sucursales', ['empresa_id' => $otra->id, 'codigo' => '0001', 'nombre' => 'Válida'])
            ->assertSessionHasNoErrors();
    }

    public function test_series_can_be_registered_for_every_document_type(): void
    {
        $sucursal = Sucursal::factory()->create();
        $this->actuarComo($this->usuario(), $sucursal);

        foreach (['BOLETA' => 'B001', 'FACTURA' => 'F001', 'NOTA_VENTA' => 'NV01', 'GUIA_REMISION' => 'T001', 'NOTA_CREDITO' => 'FC01', 'NOTA_DEBITO' => 'FD01'] as $tipo => $codigo) {
            $this->post("/sucursales/{$sucursal->id}/series", ['tipo_documento' => $tipo, 'codigo_serie' => $codigo, 'numero_actual' => 1])
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(6, $sucursal->series()->count());
    }

    public function test_a_series_can_only_be_changed_through_its_own_branch(): void
    {
        $sucursal = Sucursal::factory()->create();
        $otra = Sucursal::factory()->create();

        $this->actuarComo($this->usuario(), $sucursal)
            ->post("/sucursales/{$sucursal->id}/series", ['tipo_documento' => 'BOLETA', 'codigo_serie' => 'b001', 'numero_actual' => 1])
            ->assertSessionHasNoErrors();
        $serie = Serie::sole();
        $this->assertSame('B001', $serie->codigo_serie);

        $this->delete("/sucursales/{$otra->id}/series/{$serie->id}")->assertNotFound();
        $this->assertModelExists($serie);
    }

    public function test_sucursal_owns_blocks_records_from_another_branch(): void
    {
        Route::delete('_prueba/series/{serie}', fn (Serie $serie) => 'ok')
            ->middleware([SubstituteBindings::class, EnsureBelongsToActiveSucursal::class]);
        $activa = Sucursal::factory()->create();
        $propia = $activa->series()->create(['tipo_documento' => 'BOLETA', 'codigo_serie' => 'B001']);
        $ajena = Sucursal::factory()->create()->series()->create(['tipo_documento' => 'BOLETA', 'codigo_serie' => 'B002']);

        $this->withSession(['sucursal_activa_id' => $activa->id])
            ->delete("/_prueba/series/{$propia->id}")->assertOk();
        $this->delete("/_prueba/series/{$ajena->id}")->assertForbidden();
    }
}
