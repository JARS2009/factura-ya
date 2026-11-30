<?php

namespace Tests\Feature\Tenant;

use App\Models\Comprobante;
use App\Models\ComprobanteDetalle;
use App\Models\Role;
use App\Models\Sucursal;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TenantTestCase;

class DashboardMetricsTest extends TenantTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-15 12:00:00');
    }

    /** @param array<string, mixed> $atributos */
    private function emitido(Sucursal $sucursal, float $total, array $atributos = []): Comprobante
    {
        return Comprobante::factory()->create([
            'sucursal_id' => $sucursal->id,
            'mto_imp_venta' => $total,
            ...$atributos,
        ]);
    }

    public function test_sales_count_only_accepted_documents_of_the_active_branch_in_soles(): void
    {
        [$sucursal, $otra] = [Sucursal::factory()->create(), Sucursal::factory()->create()];
        $this->emitido($sucursal, 100);
        $this->emitido($sucursal, 30, ['tipo_documento' => Comprobante::TIPO_NOTA_CREDITO]);
        $this->emitido($sucursal, 5, ['tipo_documento' => Comprobante::TIPO_NOTA_DEBITO]);
        $this->emitido($sucursal, 200, ['moneda' => 'USD']);
        $this->emitido($sucursal, 500, ['estado' => Comprobante::ESTADO_RECHAZADO]);
        $this->emitido($sucursal, 500, ['estado' => Comprobante::ESTADO_PENDIENTE]);
        $this->emitido($sucursal, 500, ['estado' => Comprobante::ESTADO_ANULADO]);
        $this->emitido($sucursal, 500, ['entorno' => 'produccion']);
        $this->emitido($otra, 500);

        $response = $this->actuarComo($this->usuario(), $sucursal)->get('/dashboard');

        $response->assertInertia(fn (Assert $page) => $page
            ->where('resumen.hoy.total', 75)
            ->where('resumen.mes.total', 75)
            ->where('resumen.mes.dolares', 200)
            ->where('resumen.emitidos.total', 4)
            ->where('resumen.porRevisar', ['pendientes' => 1, 'rechazados' => 1])
            ->has('resumen.dias', 14)
            ->where('resumen.dias.13.total', 75));
    }

    public function test_today_and_this_month_are_compared_with_the_same_period_before(): void
    {
        $sucursal = Sucursal::factory()->create();
        $this->emitido($sucursal, 80);
        $this->emitido($sucursal, 50, ['fecha_emision' => '2026-11-14 23:59:00']);
        $this->emitido($sucursal, 40, ['fecha_emision' => '2026-10-15 18:00:00']);
        $this->emitido($sucursal, 999, ['fecha_emision' => '2026-10-16 00:00:00']);

        $response = $this->actuarComo($this->usuario(), $sucursal)->get('/dashboard');

        $response->assertInertia(fn (Assert $page) => $page
            ->where('resumen.hoy', ['total' => 80, 'anterior' => 50])
            ->where('resumen.mes.total', 130)
            ->where('resumen.mes.anterior', 40));
    }

    public function test_a_company_in_production_does_not_mix_test_documents(): void
    {
        $sucursal = Sucursal::factory()->create();
        $sucursal->empresa->configuracion()->create(['tipo_envio' => 'produccion']);
        $this->emitido($sucursal, 100, ['entorno' => 'produccion']);
        $this->emitido($sucursal, 500);

        $response = $this->actuarComo($this->usuario(), $sucursal)->get('/dashboard');

        $response->assertInertia(fn (Assert $page) => $page
            ->where('resumen.entorno', 'produccion')
            ->where('resumen.hoy.total', 100)
            ->has('resumen.recientes', 1));
    }

    public function test_an_operator_sees_recent_documents_and_products_of_their_branch_only(): void
    {
        [$sucursal, $otra] = [Sucursal::factory()->create(), Sucursal::factory()->create()];
        $propio = $this->emitido($sucursal, 118);
        $ajeno = $this->emitido($otra, 500);
        ComprobanteDetalle::factory()->create(['comprobante_id' => $propio->id, 'descripcion' => 'Propio', 'cantidad' => 2]);
        ComprobanteDetalle::factory()->create(['comprobante_id' => $ajeno->id, 'descripcion' => 'Ajeno']);
        $operador = $this->usuario(Role::OPERADOR);
        $operador->sucursales()->attach($sucursal);

        $response = $this->actuarComo($operador, $sucursal)->get('/dashboard');

        $response->assertInertia(fn (Assert $page) => $page
            ->has('resumen.recientes', 1)
            ->where('resumen.recientes.0.numero', $propio->numero)
            ->where('resumen.productos', [['descripcion' => 'Propio', 'cantidad' => 2, 'total' => 118]]));
    }
}
