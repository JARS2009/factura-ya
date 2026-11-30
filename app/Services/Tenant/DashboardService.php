<?php

namespace App\Services\Tenant;

use App\Models\Comprobante;
use App\Models\ComprobanteDetalle;
use App\Models\Sucursal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Indicadores del panel principal para una sucursal.
 *
 * Venta es lo que SUNAT aceptó: boletas, facturas y notas de débito suman; las notas de
 * crédito restan. Soles y dólares nunca se mezclan, y solo se cuenta el entorno (beta o
 * producción) con el que la empresa emite hoy.
 */
class DashboardService
{
    private const DIAS_GRAFICO = 14;

    /**
     * @return array{
     *     entorno: string,
     *     hoy: array{total: float, anterior: float},
     *     mes: array{total: float, anterior: float, dolares: float},
     *     emitidos: array{total: int, anterior: int},
     *     porRevisar: array{pendientes: int, rechazados: int},
     *     dias: list<array{fecha: string, total: float, anterior: float}>,
     *     tipos: list<array{tipo: string, cantidad: int, total: float}>,
     *     productos: list<array{descripcion: string, cantidad: float, total: float}>,
     *     recientes: list<array{id: int, numero: string, tipo: string, cliente: string, total: float, moneda: string, estado: string, fecha: string}>,
     * }
     */
    public function resumen(int $sucursalId): array
    {
        $entorno = Sucursal::query()
            ->with('empresa.configuracion')
            ->findOrFail($sucursalId)
            ->empresa?->configuracion->tipo_envio ?? 'beta';

        $hoy = today();
        $inicioMes = $hoy->copy()->startOfMonth();
        // El mes anterior se compara hasta el mismo día, no completo.
        $mismoDiaAnterior = $hoy->copy()->subMonthNoOverflow();
        $inicioMesAnterior = $mismoDiaAnterior->copy()->startOfMonth();
        $inicioGrafico = $hoy->copy()->subDays(self::DIAS_GRAFICO - 1);
        $inicioGraficoAnterior = $inicioGrafico->copy()->subDays(self::DIAS_GRAFICO);

        $base = fn (): Builder => Comprobante::query()
            ->where('sucursal_id', $sucursalId)
            ->where('entorno', $entorno);

        $filas = $base()
            ->where('estado', Comprobante::ESTADO_ACEPTADO)
            ->whereBetween('fecha_emision', [
                $inicioMesAnterior->min($inicioGraficoAnterior),
                $hoy->copy()->endOfDay(),
            ])
            ->toBase()
            ->selectRaw('DATE(fecha_emision) as dia, tipo_documento, moneda, SUM(mto_imp_venta) as total, COUNT(*) as cantidad')
            ->groupBy(DB::raw('DATE(fecha_emision)'), 'tipo_documento', 'moneda')
            ->get();

        $entre = fn (string $desde, string $hasta): Collection => $filas
            ->filter(fn (stdClass $fila): bool => $fila->dia >= $desde && $fila->dia <= $hasta);

        $delMes = $entre($inicioMes->toDateString(), $hoy->toDateString());
        $delMesAnterior = $entre($inicioMesAnterior->toDateString(), $mismoDiaAnterior->toDateString());

        $dias = [];

        for ($i = 0; $i < self::DIAS_GRAFICO; $i++) {
            $fecha = $inicioGrafico->copy()->addDays($i)->toDateString();
            $previa = $inicioGraficoAnterior->copy()->addDays($i)->toDateString();

            $dias[] = [
                'fecha' => $fecha,
                'total' => $this->ventas($entre($fecha, $fecha)),
                'anterior' => $this->ventas($entre($previa, $previa)),
            ];
        }

        $ayer = $hoy->copy()->subDay()->toDateString();

        return [
            'entorno' => $entorno,
            'hoy' => [
                'total' => $this->ventas($entre($hoy->toDateString(), $hoy->toDateString())),
                'anterior' => $this->ventas($entre($ayer, $ayer)),
            ],
            'mes' => [
                'total' => $this->ventas($delMes),
                'anterior' => $this->ventas($delMesAnterior),
                'dolares' => $this->ventas($delMes, 'USD'),
            ],
            'emitidos' => [
                'total' => (int) $delMes->sum('cantidad'),
                'anterior' => (int) $delMesAnterior->sum('cantidad'),
            ],
            'porRevisar' => [
                'pendientes' => $base()->where('estado', Comprobante::ESTADO_PENDIENTE)->count(),
                'rechazados' => $base()
                    ->where('estado', Comprobante::ESTADO_RECHAZADO)
                    ->where('fecha_emision', '>=', $inicioMes)
                    ->count(),
            ],
            'dias' => $dias,
            'tipos' => $this->porTipo($delMes),
            'productos' => $this->productosMasVendidos($sucursalId, $entorno, $inicioMes->toDateString()),
            'recientes' => array_values($base()
                ->latest('fecha_emision')
                ->latest('id')
                ->limit(6)
                ->get()
                ->map(fn (Comprobante $comprobante): array => [
                    'id' => $comprobante->id,
                    'numero' => $comprobante->numero,
                    'tipo' => $comprobante->nombreTipo(),
                    'cliente' => $comprobante->cliente_nombre,
                    'total' => (float) $comprobante->mto_imp_venta,
                    'moneda' => $comprobante->moneda,
                    'estado' => $comprobante->estado,
                    'fecha' => $comprobante->fecha_emision->format('d/m H:i'),
                ])
                ->all()),
        ];
    }

    /** @param Collection<int, stdClass> $filas */
    private function ventas(Collection $filas, string $moneda = 'PEN'): float
    {
        return round((float) $filas
            ->where('moneda', $moneda)
            ->sum(fn (stdClass $fila): float => (float) $fila->total
                * ($fila->tipo_documento === Comprobante::TIPO_NOTA_CREDITO ? -1 : 1)), 2);
    }

    /**
     * Comprobantes del mes por tipo. El importe es solo en soles.
     *
     * @param  Collection<int, stdClass>  $filas
     * @return list<array{tipo: string, cantidad: int, total: float}>
     */
    private function porTipo(Collection $filas): array
    {
        return array_values($filas
            ->groupBy('tipo_documento')
            ->map(fn (Collection $grupo, string|int $tipo): array => [
                'tipo' => Comprobante::NOMBRES[str_pad((string) $tipo, 2, '0', STR_PAD_LEFT)] ?? 'COMPROBANTE',
                'cantidad' => (int) $grupo->sum('cantidad'),
                'total' => round((float) $grupo->where('moneda', 'PEN')->sum('total'), 2),
            ])
            ->sortByDesc('cantidad')
            ->all());
    }

    /**
     * Cinco productos con más importe vendido en soles este mes; las notas de crédito restan.
     *
     * @return list<array{descripcion: string, cantidad: float, total: float}>
     */
    private function productosMasVendidos(int $sucursalId, string $entorno, string $desde): array
    {
        $signo = "CASE WHEN comprobantes.tipo_documento = '07' THEN -1 ELSE 1 END";

        return array_values(ComprobanteDetalle::query()
            ->join('comprobantes', 'comprobantes.id', '=', 'comprobante_detalles.comprobante_id')
            ->where('comprobantes.sucursal_id', $sucursalId)
            ->where('comprobantes.entorno', $entorno)
            ->where('comprobantes.estado', Comprobante::ESTADO_ACEPTADO)
            ->where('comprobantes.moneda', 'PEN')
            ->whereIn('comprobantes.tipo_documento', [
                Comprobante::TIPO_FACTURA,
                Comprobante::TIPO_BOLETA,
                Comprobante::TIPO_NOTA_CREDITO,
            ])
            ->whereDate('comprobantes.fecha_emision', '>=', $desde)
            ->toBase()
            ->selectRaw("comprobante_detalles.descripcion, SUM(comprobante_detalles.cantidad * {$signo}) as cantidad, SUM(comprobante_detalles.total * {$signo}) as total")
            ->groupBy('comprobante_detalles.descripcion')
            ->orderByDesc('total')
            ->limit(5)
            ->get()
            ->filter(fn (stdClass $fila): bool => (float) $fila->total > 0)
            ->map(fn (stdClass $fila): array => [
                'descripcion' => (string) $fila->descripcion,
                'cantidad' => round((float) $fila->cantidad, 3),
                'total' => round((float) $fila->total, 2),
            ])
            ->all());
    }
}
