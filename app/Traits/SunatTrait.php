<?php

declare(strict_types=1);

namespace App\Traits;

use NumberFormatter;

/**
 * Cálculo de importes de boletas y facturas, común a los dos métodos de emisión.
 *
 * Los precios de ítems gravados llegan con IGV. En un ítem gratuito el precio es el valor
 * referencial: se informa a SUNAT pero no se cobra.
 */
trait SunatTrait
{
    /** Gratuita según la afectación del producto: gravado, exonerado, inafecto (catálogo 07). */
    public const AFECTACION_GRATUITA = ['10' => '11', '20' => '21', '30' => '31'];

    /**
     * @param  array<int, array{
     *     producto_id: int|null,
     *     codigo: string|null,
     *     descripcion: string,
     *     unidad_medida: string,
     *     cantidad: float,
     *     precio_unitario: float,
     *     descuento: float,
     *     tipo_afectacion_igv: string,
     *     impuesto_bolsa: bool,
     * }>  $items
     * @param  float  $descuentoGlobal  Con IGV; solo reduce las operaciones gravadas.
     * @param  float  $icbperPorBolsa  En la moneda del comprobante.
     * @param  bool  $descuentoEnPrecio  Las notas no declaran descuentos: el valor unitario ya es el neto.
     * @return array{
     *     detalles: array<int, array<string, mixed>>,
     *     mto_oper_gravadas: float,
     *     mto_oper_exoneradas: float,
     *     mto_oper_inafectas: float,
     *     mto_oper_gratuitas: float,
     *     mto_igv: float,
     *     mto_igv_gratuitas: float,
     *     icbper: float,
     *     total_impuestos: float,
     *     valor_venta: float,
     *     sub_total: float,
     *     mto_imp_venta: float,
     *     mto_descuento_global: float,
     *     cargo_descuento_global: array{cod_tipo: string, monto_base: float, factor: float, monto: float}|null,
     * }
     */
    public function calcularTotalesSunat(array $items, float $descuentoGlobal, float $porcentajeIgv, float $icbperPorBolsa, bool $descuentoEnPrecio = false): array
    {
        $factorIgv = $porcentajeIgv / 100;
        $detalles = array_map(fn (array $item): array => $this->calcularLinea($item, $porcentajeIgv, $icbperPorBolsa), $items);

        if ($descuentoEnPrecio) {
            $detalles = array_map(static function (array $d): array {
                if ($d['cargo_descuento'] !== null) {
                    $d['mto_valor_unitario'] = round($d['mto_base_igv'] / $d['cantidad'], 10);
                    $d['cargo_descuento'] = null;
                }

                // En una nota de débito SUNAT rechaza (3101) una tasa en líneas sin IGV.
                if (! in_array($d['tipo_afectacion_igv'], ['10', '11'], true)) {
                    $d['porcentaje_igv'] = 0.0;
                }

                return $d;
            }, $detalles);
        }

        $sumar = static fn (string $campo, array $afectaciones): float => round(array_sum(array_map(
            static fn (array $d): float => in_array($d['tipo_afectacion_igv'], $afectaciones, true) ? $d[$campo] : 0.0,
            $detalles,
        )), 2);

        $gratuitas = array_values(self::AFECTACION_GRATUITA);
        $gravadas = $sumar('mto_valor_venta', ['10']);
        $exoneradas = $sumar('mto_valor_venta', ['20']);
        $inafectas = $sumar('mto_valor_venta', ['30']);
        $igv = $sumar('igv', ['10']);
        $icbper = round(array_sum(array_column($detalles, 'icbper')), 2);

        $descuentoGlobal = round($descuentoGlobal, 2);
        $cargoGlobal = null;

        if ($descuentoGlobal > 0 && $gravadas > 0) {
            $descuentoBase = round($descuentoGlobal / (1 + $factorIgv), 2);
            $cargoGlobal = [
                'cod_tipo' => '02',
                'monto_base' => $gravadas,
                'factor' => round($descuentoBase / $gravadas, 5),
                'monto' => $descuentoBase,
            ];
            $gravadas = round($gravadas - $descuentoBase, 2);
            // El descuento (con IGV) se reparte entre base e IGV sin perder céntimos.
            $igv = round($igv - ($descuentoGlobal - $descuentoBase), 2);
        }

        $valorVenta = round($gravadas + $exoneradas + $inafectas, 2);
        $totalImpuestos = round($igv + $icbper, 2);
        $total = round($valorVenta + $totalImpuestos, 2);

        return [
            'detalles' => $detalles,
            'mto_oper_gravadas' => $gravadas,
            'mto_oper_exoneradas' => $exoneradas,
            'mto_oper_inafectas' => $inafectas,
            'mto_oper_gratuitas' => $sumar('mto_valor_venta', $gratuitas),
            'mto_igv' => $igv,
            'mto_igv_gratuitas' => $sumar('igv', $gratuitas),
            'icbper' => $icbper,
            'total_impuestos' => $totalImpuestos,
            'valor_venta' => $valorVenta,
            'sub_total' => $total,
            'mto_imp_venta' => $total,
            'mto_descuento_global' => $cargoGlobal ? $descuentoGlobal : 0.0,
            'cargo_descuento_global' => $cargoGlobal,
        ];
    }

    /**
     * Leyendas del catálogo 52: monto en letras, transferencia gratuita y detracción.
     *
     * @return array<int, array{code: string, value: string}>
     */
    public function generarLeyendas(float $monto, string $moneda, bool $todoGratuito = false, bool $conDetraccion = false): array
    {
        $leyendas = [['code' => '1000', 'value' => $this->montoEnLetras($monto, $moneda)]];

        if ($todoGratuito) {
            $leyendas[] = ['code' => '1002', 'value' => 'TRANSFERENCIA GRATUITA DE UN BIEN Y/O SERVICIO PRESTADO GRATUITAMENTE'];
        }

        if ($conDetraccion) {
            $leyendas[] = ['code' => '2006', 'value' => 'Operación sujeta al Sistema de Pago de Obligaciones Tributarias con el Gobierno Central'];
        }

        return $leyendas;
    }

    /** Ej. «CIENTO DIEZ CON 50/100 SOLES». */
    public function montoEnLetras(float $monto, string $moneda): string
    {
        [$enteros, $centimos] = explode('.', number_format($monto, 2, '.', ''));
        $letras = (string) (new NumberFormatter('es_PE', NumberFormatter::SPELLOUT))->format((int) $enteros);

        // ICU separa sílabas con guiones suaves (U+00AD) y usa la forma «uno» ante el nombre de la moneda.
        $letras = str_replace("\u{AD}", '', $letras);

        return mb_strtoupper("{$letras} con {$centimos}/100 ".($moneda === 'USD' ? 'dólares americanos' : 'soles'));
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function calcularLinea(array $item, float $porcentajeIgv, float $icbperPorBolsa): array
    {
        $cantidad = (float) $item['cantidad'];
        $precio = round((float) $item['precio_unitario'], 2);
        $afectacion = (string) $item['tipo_afectacion_igv'];
        $gratuito = in_array($afectacion, self::AFECTACION_GRATUITA, true);
        $gravado = in_array($afectacion, ['10', '11'], true);
        $divisor = $gravado ? 1 + $porcentajeIgv / 100 : 1;

        $descuento = $gratuito ? 0.0 : round((float) $item['descuento'], 2);
        // El total con IGV es la fuente de verdad: base + IGV suman exactamente ese bruto.
        $bruto = round($cantidad * $precio - $descuento, 2);
        $base = round($bruto / $divisor, 2);
        $igv = $gravado ? round($bruto - $base, 2) : 0.0;
        $icbper = $item['impuesto_bolsa'] ? round($cantidad * $icbperPorBolsa, 2) : 0.0;

        $cargoDescuento = null;

        if ($descuento > 0) {
            $baseSinDescuento = round($cantidad * $precio / $divisor, 2);
            $montoDescuento = round($baseSinDescuento - $base, 2);
            $cargoDescuento = [
                'cod_tipo' => '00',
                'monto_base' => $baseSinDescuento,
                'factor' => $baseSinDescuento > 0 ? round($montoDescuento / $baseSinDescuento, 5) : 0.0,
                'monto' => $montoDescuento,
            ];
        }

        return [
            'producto_id' => $item['producto_id'] ?? null,
            'codigo' => $item['codigo'] ?? null,
            'descripcion' => $item['descripcion'],
            'unidad_medida' => $item['unidad_medida'],
            'cantidad' => $cantidad,
            'precio_unitario' => $precio,
            'descuento' => $descuento,
            'tipo_afectacion_igv' => $afectacion,
            'impuesto_bolsa' => (bool) $item['impuesto_bolsa'],
            'gratuito' => $gratuito,
            'mto_valor_unitario' => $gratuito ? 0.0 : round($precio / $divisor, 10),
            'mto_valor_gratuito' => $gratuito ? round($precio / $divisor, 10) : null,
            'mto_precio_unitario' => $gratuito ? 0.0 : round($bruto / $cantidad, 10),
            'mto_base_igv' => $base,
            'porcentaje_igv' => $porcentajeIgv,
            'igv' => $igv,
            'factor_icbper' => $item['impuesto_bolsa'] ? $icbperPorBolsa : null,
            'icbper' => $icbper,
            'total_impuestos' => round($igv + $icbper, 2),
            'mto_valor_venta' => $base,
            'cargo_descuento' => $cargoDescuento,
            'total' => $gratuito ? $icbper : round($bruto + $icbper, 2),
        ];
    }
}
