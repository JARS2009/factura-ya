<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facturacion;

use App\Http\Controllers\Controller;
use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use App\Models\MetodoPago;
use App\Models\Serie;
use App\Models\Sucursal;
use App\Services\Facturacion\FacturacionService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Pantalla única de emisión de boletas y facturas. */
class EmisionController extends Controller
{
    public function __construct(private readonly FacturacionService $facturacion) {}

    public function index(Request $request): Response
    {
        $sucursalId = (int) session('sucursal_activa_id');
        $sucursal = Sucursal::query()->with('empresa.configuracion')->findOrFail($sucursalId);
        $configuracion = $sucursal->empresa?->configuracion;
        $metodo = $configuracion->metodo_emision ?? ConfiguracionEmpresa::METODO_CERTIFICADO;
        $ruta = $metodo === ConfiguracionEmpresa::METODO_PSE ? 'facturacion.pse' : 'facturacion.certificado';

        return Inertia::render('facturacion/Emitir', [
            'emision' => [
                'metodo' => $metodo,
                'entorno' => $configuracion->tipo_envio ?? ConfiguracionEmpresa::ENVIO_BETA,
                // El controlador que corresponde al método configurado en la empresa.
                'url' => route("{$ruta}.store", absolute: false),
                'igv' => (float) ($configuracion->igv ?? 18),
                'icbper' => (float) config('facturacion.icbper'),
                'cuenta_detraccion' => $configuracion?->cuenta_detraccion,
                'impedimentos' => $this->facturacion->impedimentos($sucursal),
                'hoy' => now()->toDateString(),
                'fecha_minima' => now()->subDays((int) config('facturacion.dias_emision_atrasada'))->toDateString(),
                'maximo_sin_documento' => (float) config('facturacion.boleta_maximo_sin_documento'),
                'detraccion_referencia' => (float) config('facturacion.detraccion.monto_referencia'),
            ],
            'series' => Serie::query()
                ->where('sucursal_id', $sucursalId)
                ->whereIn('tipo_documento', [Serie::TIPO_BOLETA, Serie::TIPO_FACTURA])
                ->where('estado', 'activo')
                ->orderBy('codigo_serie')
                ->get(['id', 'tipo_documento', 'codigo_serie', 'numero_actual', 'imprimir_automatico']),
            'metodosPago' => MetodoPago::query()
                ->where('is_active', true)
                ->orderBy('id')
                ->get(['id', 'nombre', 'requiere_referencia']),
            'detraccion' => [
                'bienes' => collect((array) config('facturacion.detraccion.bienes'))
                    ->map(fn (array $bien, int|string $codigo): array => [
                        'codigo' => (string) $codigo,
                        'nombre' => $bien[0],
                        'porcentaje' => $bien[1],
                    ])
                    ->values(),
                'medios_pago' => collect((array) config('facturacion.detraccion.medios_pago'))
                    ->map(fn (string $nombre, int|string $codigo): array => [
                        'codigo' => (string) $codigo,
                        'nombre' => $nombre,
                    ])
                    ->values(),
            ],
            'pendientes' => $this->facturacion->pendientes($sucursalId)->map($this->presentar(...)),
            'resultado' => function () use ($request, $sucursalId): ?array {
                $comprobante = $request->session()->has('comprobante_emitido')
                    ? Comprobante::query()
                        ->where('sucursal_id', $sucursalId)
                        ->whereKey($request->session()->get('comprobante_emitido'))
                        ->first()
                    : null;

                return $comprobante ? $this->presentar($comprobante) : null;
            },
        ]);
    }

    /** @return array<string, mixed> */
    private function presentar(Comprobante $comprobante): array
    {
        $base = "/facturacion/comprobantes/{$comprobante->id}";
        $ruta = $comprobante->metodo_emision === ConfiguracionEmpresa::METODO_PSE ? 'pse' : 'certificado';
        $porPse = $comprobante->metodo_emision === ConfiguracionEmpresa::METODO_PSE && $comprobante->facturalo_documento_id;
        $aceptado = $comprobante->estado === Comprobante::ESTADO_ACEPTADO;

        return [
            'id' => $comprobante->id,
            'numero' => $comprobante->numero,
            'tipo_documento' => $comprobante->tipo_documento,
            'cliente' => $comprobante->cliente_nombre,
            'moneda' => $comprobante->moneda,
            'total' => $comprobante->mto_imp_venta,
            'estado' => $comprobante->estado,
            'entorno' => $comprobante->entorno,
            'metodo' => $comprobante->metodo_emision,
            'codigo' => $comprobante->sunat_codigo,
            'mensaje' => $comprobante->sunat_mensaje,
            'notas' => $comprobante->sunat_notas ?? [],
            'pdf_url' => "{$base}/pdf",
            'ticket_url' => "{$base}/pdf?formato=ticket",
            'xml_url' => $comprobante->xml_path || ($porPse && $aceptado) ? "{$base}/xml" : null,
            'cdr_url' => $comprobante->cdr_path || ($porPse && $aceptado) ? "{$base}/cdr" : null,
            'reintentar_url' => $comprobante->estado === Comprobante::ESTADO_PENDIENTE
                ? "/facturacion/{$ruta}/comprobantes/{$comprobante->id}/reintentar"
                : null,
        ];
    }
}
