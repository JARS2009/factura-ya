<?php

namespace Tests\Feature\Tenant;

use App\Models\Cliente;
use App\Models\MetodoPago;
use App\Models\Producto;
use App\Models\Role;
use App\Models\Sucursal;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TenantTestCase;

class ConfiguracionTest extends TenantTestCase
{
    private const BASE = '/configuracion';

    protected function setUp(): void
    {
        parent::setUp();

        $this->actuarComo($this->usuario());
    }

    /** @return array<string, mixed> */
    private function producto(array $cambios = []): array
    {
        return ['codigo' => 'A-1', 'nombre' => 'Cuaderno', 'unidad_medida' => 'NIU', 'tipo_afectacion_igv' => '10', 'precio_venta' => '3.50', ...$cambios];
    }

    public function test_the_menu_shows_its_three_sections(): void
    {
        $this->get(self::BASE)->assertInertia(fn (Assert $page) => $page
            ->component('configuracion/Index')
            ->where('conteos.metodosPago', 5)
            ->where('conteos.productos', 0)
            ->where('conteos.clientes', 0));
    }

    public function test_each_section_lists_and_searches_its_records(): void
    {
        Producto::factory()->create(['nombre' => 'Lapicero Azul']);
        Producto::factory()->create(['nombre' => 'Borrador']);

        $this->get(self::BASE.'/productos?search=lapic')->assertInertia(fn (Assert $page) => $page
            ->component('configuracion/Productos')
            ->has('productos.data', 1));
        $this->get(self::BASE.'/metodos-pago')->assertInertia(fn (Assert $page) => $page->has('metodos.data', 5));
        $this->get(self::BASE.'/clientes')->assertInertia(fn (Assert $page) => $page->component('configuracion/Clientes'));
    }

    public function test_a_payment_method_can_be_added_disabled_and_removed(): void
    {
        $this->post(self::BASE.'/metodos-pago', ['nombre' => 'Vale', 'tipo' => 'otro'])->assertSessionHasNoErrors();
        $metodo = MetodoPago::query()->where('nombre', 'Vale')->sole();
        $this->post(self::BASE.'/metodos-pago', ['nombre' => 'Vale', 'tipo' => 'otro'])->assertSessionHasErrors('nombre');

        $this->post(self::BASE."/metodos-pago/{$metodo->id}/toggle-activo");
        $this->assertFalse($metodo->fresh()->is_active);

        $this->delete(self::BASE."/metodos-pago/{$metodo->id}");
        $this->assertSoftDeleted($metodo);
    }

    public function test_a_product_code_is_unique_until_the_product_is_deleted(): void
    {
        $this->post(self::BASE.'/productos', $this->producto())->assertSessionHasNoErrors();
        $producto = Producto::query()->sole();
        $this->put(self::BASE."/productos/{$producto->id}", $this->producto(['precio_venta' => '4.00']))->assertSessionHasNoErrors();
        $this->assertSame('4.00', $producto->fresh()->precio_venta);
        $this->post(self::BASE.'/productos', $this->producto())->assertSessionHasErrors('codigo');

        $this->delete(self::BASE."/productos/{$producto->id}");
        $this->post(self::BASE.'/productos', $this->producto())->assertSessionHasNoErrors();
    }

    public function test_a_service_is_saved_without_the_plastic_bag_tax(): void
    {
        $this->post(self::BASE.'/productos', $this->producto(['unidad_medida' => 'ZZ', 'impuesto_bolsa' => true]))
            ->assertSessionHasErrors('impuesto_bolsa');
        $this->post(self::BASE.'/productos', $this->producto(['unidad_medida' => 'ZZ', 'impuesto_bolsa' => false]))
            ->assertSessionHasNoErrors();

        $this->assertSame('ZZ', Producto::query()->sole()->unidad_medida);
    }

    public function test_a_product_rejects_invalid_tax_and_price(): void
    {
        $this->post(self::BASE.'/productos', $this->producto(['tipo_afectacion_igv' => '99', 'precio_venta' => '-1', 'unidad_medida' => 'XX']))
            ->assertSessionHasErrors(['tipo_afectacion_igv', 'precio_venta', 'unidad_medida']);

        $this->assertSame(0, Producto::query()->count());
    }

    public function test_a_client_document_must_match_its_type_and_not_repeat(): void
    {
        $ruta = self::BASE.'/clientes';

        $this->post($ruta, ['tipo_documento' => '1', 'numero_documento' => '123', 'nombre' => 'Ana'])->assertSessionHasErrors('numero_documento');
        $this->post($ruta, ['tipo_documento' => '6', 'numero_documento' => '12345678', 'nombre' => 'Andina'])->assertSessionHasErrors('numero_documento');
        $this->post($ruta, ['tipo_documento' => '1', 'numero_documento' => '45871236', 'nombre' => 'Ana'])->assertSessionHasNoErrors();
        $this->post($ruta, ['tipo_documento' => '1', 'numero_documento' => '45871236', 'nombre' => 'Otra'])->assertSessionHasErrors('numero_documento');
        $this->post($ruta, ['tipo_documento' => '0', 'numero_documento' => '', 'nombre' => 'CLIENTES VARIOS'])->assertSessionHasNoErrors();

        $this->assertSame(2, Cliente::query()->count());
    }

    public function test_an_operator_cannot_use_configuration(): void
    {
        $this->actuarComo($this->usuario(Role::OPERADOR), Sucursal::factory()->create());

        $this->get(self::BASE)->assertForbidden();
        $this->post(self::BASE.'/productos', $this->producto())->assertForbidden();
        $this->get(self::BASE.'/clientes')->assertForbidden();
    }
}
