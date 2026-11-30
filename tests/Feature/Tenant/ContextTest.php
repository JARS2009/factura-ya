<?php

namespace Tests\Feature\Tenant;

use App\Models\Empresa;
use App\Models\Role;
use App\Models\Sucursal;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TenantTestCase;

class ContextTest extends TenantTestCase
{
    public function test_the_dashboard_requires_an_active_company_and_branch(): void
    {
        $this->actingAs($this->usuario())
            ->get('/dashboard')
            ->assertRedirect(route('context.select'));
    }

    public function test_the_only_company_and_branch_are_selected_automatically(): void
    {
        $sucursal = Sucursal::factory()->create();

        $this->actingAs($this->usuario())
            ->get('/context/select')
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('sucursal_activa_id', $sucursal->id);
    }

    public function test_asking_to_change_context_shows_the_selector_even_with_a_single_option(): void
    {
        $this->actuarComo($this->usuario())
            ->post('/context/cambiar')
            ->assertRedirect(route('context.select', ['elegir' => 1]));

        $this->get('/context/select?elegir=1')
            ->assertInertia(fn (Assert $page) => $page->component('context/Select'));
    }

    public function test_an_operator_only_sees_assigned_companies_and_branches(): void
    {
        $asignada = Sucursal::factory()->create();
        Sucursal::factory()->create(['empresa_id' => $asignada->empresa_id]);
        Sucursal::factory()->create(['empresa_id' => $asignada->empresa_id]);
        Sucursal::factory()->create();
        $operador = $this->usuario(Role::OPERADOR);
        $operador->sucursales()->attach($asignada);
        $segunda = Sucursal::factory()->create(['empresa_id' => $asignada->empresa_id]);
        $operador->sucursales()->attach($segunda);

        $this->actingAs($operador)
            ->get('/context/select')
            ->assertInertia(fn (Assert $page) => $page
                ->component('context/Select')
                ->has('empresas', 1)
                ->where('empresas.0.id', $asignada->empresa_id));

        $this->getJson("/context/sucursales/{$asignada->empresa_id}")
            ->assertJsonCount(2);
    }

    public function test_a_user_cannot_activate_a_branch_they_do_not_have_access_to(): void
    {
        [$administrador, , $ajena] = $this->administradorConEmpresaAjena();

        $this->actingAs($administrador)
            ->post('/context/store', ['empresa_id' => $ajena->empresa_id, 'sucursal_id' => $ajena->id])
            ->assertForbidden();

        $this->getJson("/context/sucursales/{$ajena->empresa_id}")->assertExactJson([]);
    }

    public function test_data_and_cache_are_isolated_between_tenants(): void
    {
        Empresa::factory()->create();
        Cache::put('clave', 'acme', 60);

        $this->entrarAlTenant($this->crearTenant('beta'));

        $this->assertSame(0, Empresa::count());
        $this->assertNull(Cache::get('clave'));
    }
}
