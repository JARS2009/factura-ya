<?php

namespace Tests\Unit\Traits;

use App\Traits\SunatTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SunatTraitTest extends TestCase
{
    private object $calculadora;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calculadora = new class
        {
            use SunatTrait;
        };
    }

    /** @param array<string, mixed> $atributos */
    private function item(array $atributos = []): array
    {
        return $atributos + [
            'producto_id' => null,
            'codigo' => null,
            'descripcion' => 'Producto',
            'unidad_medida' => 'NIU',
            'cantidad' => 1.0,
            'precio_unitario' => 118.0,
            'descuento' => 0.0,
            'tipo_afectacion_igv' => '10',
            'impuesto_bolsa' => false,
        ];
    }

    public function test_the_tax_is_taken_out_of_the_price_without_losing_cents(): void
    {
        $totales = $this->calculadora->calcularTotalesSunat([$this->item(['cantidad' => 3.0, 'precio_unitario' => 10.0])], 0, 18, 0.5);

        $this->assertSame(25.42, $totales['mto_oper_gravadas']);
        $this->assertSame(4.58, $totales['mto_igv']);
        $this->assertSame(30.0, $totales['mto_imp_venta']);
    }

    public function test_each_tax_affectation_is_totalled_apart_and_free_items_are_not_charged(): void
    {
        $totales = $this->calculadora->calcularTotalesSunat([
            $this->item(),
            $this->item(['tipo_afectacion_igv' => '20', 'precio_unitario' => 50.0]),
            $this->item(['tipo_afectacion_igv' => '30', 'precio_unitario' => 20.0]),
            $this->item(['tipo_afectacion_igv' => '11', 'precio_unitario' => 59.0]),
        ], 0, 18, 0.5);

        $this->assertSame(100.0, $totales['mto_oper_gravadas']);
        $this->assertSame(50.0, $totales['mto_oper_exoneradas']);
        $this->assertSame(20.0, $totales['mto_oper_inafectas']);
        $this->assertSame(50.0, $totales['mto_oper_gratuitas']);
        $this->assertSame(9.0, $totales['mto_igv_gratuitas']);
        $this->assertSame(188.0, $totales['mto_imp_venta']);
    }

    public function test_discounts_reduce_the_base_and_the_tax(): void
    {
        $totales = $this->calculadora->calcularTotalesSunat([$this->item(['cantidad' => 2.0, 'descuento' => 11.8])], 23.6, 18, 0.5);

        // Línea: 236 - 11.80 = 224.20 (base 190). Descuento global 23.60 (base 20).
        $this->assertSame(170.0, $totales['mto_oper_gravadas']);
        $this->assertSame(30.6, $totales['mto_igv']);
        $this->assertSame(200.6, $totales['mto_imp_venta']);
        $this->assertSame(['cod_tipo' => '00', 'monto_base' => 200.0, 'factor' => 0.05, 'monto' => 10.0], $totales['detalles'][0]['cargo_descuento']);
        $this->assertSame('02', $totales['cargo_descuento_global']['cod_tipo']);
    }

    public function test_the_plastic_bag_tax_is_added_per_bag(): void
    {
        $totales = $this->calculadora->calcularTotalesSunat([
            $this->item(['cantidad' => 4.0, 'precio_unitario' => 0.59, 'impuesto_bolsa' => true]),
        ], 0, 18, 0.5);

        $this->assertSame(2.0, $totales['icbper']);
        $this->assertSame(2.0, $totales['mto_oper_gravadas']);
        $this->assertSame(2.36, $totales['total_impuestos']);
        $this->assertSame(4.36, $totales['mto_imp_venta']);
    }

    #[DataProvider('montos')]
    public function test_the_amount_is_written_in_words(float $monto, string $moneda, string $esperado): void
    {
        $this->assertSame($esperado, $this->calculadora->montoEnLetras($monto, $moneda));
    }

    /** @return array<string, array{float, string, string}> */
    public static function montos(): array
    {
        return [
            'cero' => [0, 'PEN', 'CERO CON 00/100 SOLES'],
            'con céntimos' => [1180.5, 'PEN', 'MIL CIENTO OCHENTA CON 50/100 SOLES'],
            'en dólares' => [21.09, 'USD', 'VEINTIUNO CON 09/100 DÓLARES AMERICANOS'],
        ];
    }
}
