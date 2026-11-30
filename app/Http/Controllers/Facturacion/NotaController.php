<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facturacion;

use App\Http\Controllers\Controller;
use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use App\Models\Serie;
use App\Models\Sucursal;
use App\Services\Facturacion\FacturacionService;
use App\Services\Facturacion\NotaService;
use App\Traits\PresentaComprobante;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Pantalla de notas de crédito y débito. Cualquier rol puede usarla desde su sucursal. */
class NotaController extends Controller
{
    use PresentaComprobante;

    public function __construct(
        private readonly FacturacionService $facturacion,
        private readonly NotaService $notas,
    ) {}

    public function index(Request $request): Response
    {
        $sucursalId = (int) session('sucursal_activa_id');
        $sucursal = Sucursal::query()->with('empresa.configuracion')->findOrFail($sucursalId);
        $configuracion = $sucursal->empresa?->configuracion;
        $ruta = $configuracion?->usaPse() ? 'facturacion.pse' : 'facturacion.certificado';

        return Inertia::render('facturacion/Notas', [
            'emision' => [
                'metodo' => $configuracion->metodo_emision ?? ConfiguracionEmpresa::METODO_CERTIFICADO,
                'entorno' => $configuracion->tipo_envio ?? ConfiguracionEmpresa::ENVIO_BETA,
                'url' => route("{$ruta}.notas", absolute: false),
                'icbper' => (float) config('facturacion.icbper'),
                'impedimentos' => $this->facturacion->impedimentos($sucursal),
                'hoy' => now()->toDateString(),
                'fecha_minima' => now()->subDays((int) config('facturacion.dias_emision_atrasada'))->toDateString(),
            ],
            'series' => Serie::query()
                ->where('sucursal_id', $sucursalId)
                ->whereIn('tipo_documento', [Serie::TIPO_NOTA_CREDITO, Serie::TIPO_NOTA_DEBITO])
                ->where('estado', 'activo')
                ->orderBy('codigo_serie')
                ->get(['id', 'tipo_documento', 'codigo_serie', 'numero_actual']),
            'comprobanteInicial' => $request->integer('comprobante') ?: null,
            'tipoInicial' => $request->query('tipo') === Comprobante::TIPO_NOTA_DEBITO ? Comprobante::TIPO_NOTA_DEBITO : Comprobante::TIPO_NOTA_CREDITO,
            'pendientes' => $this->facturacion->pendientes($sucursalId, notas: true)->map($this->presentar(...)),
            'resultado' => fn (): ?array => $this->resultadoDeLaSesion($request, $sucursalId),
        ]);
    }

    /** Boletas y facturas aceptadas de la sucursal que coinciden por número o cliente. */
    public function buscar(Request $request): JsonResponse
    {
        $texto = $request->string('q')->trim()->value();

        $encontrados = Comprobante::query()
            ->where('sucursal_id', (int) session('sucursal_activa_id'))
            ->whereIn('tipo_documento', [Comprobante::TIPO_FACTURA, Comprobante::TIPO_BOLETA])
            ->where('estado', Comprobante::ESTADO_ACEPTADO)
            ->when($texto !== '', function ($query) use ($texto): void {
                $query->where(function ($query) use ($texto): void {
                    if (preg_match('/^([A-Za-z0-9]{4})-?0*(\d+)$/', $texto, $partes)) {
                        $query->orWhere(fn ($q) => $q->where('serie', mb_strtoupper($partes[1]))->where('correlativo', (int) $partes[2]));
                    }

                    $query->orWhereLike('cliente_nombre', "%{$texto}%")
                        ->orWhereLike('cliente_numero_documento', "{$texto}%")
                        ->orWhereLike('serie', "{$texto}%");
                });
            })
            ->latest('id')
            ->limit(10)
            ->get();

        return response()->json($encontrados->map(fn (Comprobante $c): array => [
            'id' => $c->id,
            'numero' => $c->numero,
            'tipo' => $c->nombreTipo(),
            'cliente' => $c->cliente_nombre,
            'fecha' => $c->fecha_emision->format('d/m/Y'),
            'moneda' => $c->moneda,
            'total' => $c->mto_imp_venta,
        ]));
    }

    /** Todo lo que la pantalla carga sola al elegir el comprobante. La ruta exige `sucursal.owns`. */
    public function referencia(Comprobante $comprobante): JsonResponse
    {
        if ($impedimento = $this->notas->impedimento($comprobante)) {
            return response()->json(['message' => $impedimento], 422);
        }

        $datos = $comprobante->datos_emision;

        return response()->json([
            'id' => $comprobante->id,
            'numero' => $comprobante->numero,
            'serie' => $comprobante->serie,
            'tipo_documento' => $comprobante->tipo_documento,
            'tipo' => $comprobante->nombreTipo(),
            'fecha_emision' => $comprobante->fecha_emision->toDateString(),
            'entorno' => $comprobante->entorno,
            'cliente' => $datos['cliente'],
            'moneda' => $comprobante->moneda,
            'tipo_cambio' => $datos['tipo_cambio'] ?? null,
            'porcentaje_igv' => $datos['porcentaje_igv'],
            'forma_pago' => $comprobante->forma_pago,
            'saldo_credito' => $datos['monto_neto_pendiente'] ?? null,
            'total' => (float) $comprobante->mto_imp_venta,
            'disponible' => $this->notas->disponible($comprobante),
            'motivos' => collect([Comprobante::TIPO_NOTA_CREDITO, Comprobante::TIPO_NOTA_DEBITO])
                ->mapWithKeys(fn (string $tipo): array => [$tipo => collect($this->notas->motivos($tipo, $comprobante))
                    ->map(fn (string $nombre, int|string $codigo): array => ['codigo' => str_pad((string) $codigo, 2, '0', STR_PAD_LEFT), 'nombre' => $nombre])
                    ->values()]),
            'lineas' => $this->notas->lineasDeReferencia($comprobante),
        ]);
    }
}
