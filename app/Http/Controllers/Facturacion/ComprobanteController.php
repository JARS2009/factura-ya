<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facturacion;

use App\Http\Controllers\Controller;
use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use App\Models\VoidedDetail;
use App\Models\VoidedDocument;
use App\Services\Facturacion\ComprobantePdfService;
use App\Services\Facturacion\NotaService;
use App\Services\Facturacion\Pse\FacturaloEmisionService;
use App\Services\Facturacion\VoidedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Listado, descarga de archivos y anulación de comprobantes emitidos. */
class ComprobanteController extends Controller
{
    public function __construct(
        private readonly ComprobantePdfService $pdf,
        private readonly FacturaloEmisionService $pse,
        private readonly VoidedService $voided,
        private readonly NotaService $notas,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $sucursalId = (int) session('sucursal_activa_id');
        $empresaId = (int) session('empresa_activa_id');
        // Una fecha mal escrita en la URL se ignora: la base no debe recibirla.
        $fecha = static function (string $campo) use ($request): string {
            if (! $request->has($campo)) {
                return today()->toDateString();
            }

            $valor = (string) $request->input($campo, '');

            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) ? $valor : '';
        };
        $fechaDesde = $fecha('fecha_desde');
        $fechaHasta = $fecha('fecha_hasta');

        $baseQuery = Comprobante::query()->where('sucursal_id', $sucursalId);

        if ($fechaDesde !== '') {
            $baseQuery->whereDate('fecha_emision', '>=', $fechaDesde);
        }
        if ($fechaHasta !== '') {
            $baseQuery->whereDate('fecha_emision', '<=', $fechaHasta);
        }

        $resumen = [
            'total' => (clone $baseQuery)->count(),
            'aceptados' => (clone $baseQuery)->where('estado', Comprobante::ESTADO_ACEPTADO)->count(),
            'pendientes' => (clone $baseQuery)->where('estado', Comprobante::ESTADO_PENDIENTE)->count(),
            'rechazados' => (clone $baseQuery)->where('estado', Comprobante::ESTADO_RECHAZADO)->count(),
            'anulados' => (clone $baseQuery)->where('estado', Comprobante::ESTADO_ANULADO)->count(),
            'boletas' => (clone $baseQuery)->where('tipo_documento', Comprobante::TIPO_BOLETA)->count(),
            'facturas' => (clone $baseQuery)->where('tipo_documento', Comprobante::TIPO_FACTURA)->count(),
            'notas' => (clone $baseQuery)->whereIn('tipo_documento', [Comprobante::TIPO_NOTA_CREDITO, Comprobante::TIPO_NOTA_DEBITO])->count(),
        ];

        $query = (clone $baseQuery)
            ->with(['metodoPago:id,nombre', 'user:id,name', 'voidedDetails.voidedDocument', 'comprobanteAfectado', 'notas']);

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search): void {
                $q->whereLike('serie', "%{$search}%")
                    ->orWhereLike('nombre_archivo', "%{$search}%")
                    ->orWhereLike('cliente_nombre', "%{$search}%")
                    ->orWhereLike('cliente_numero_documento', "%{$search}%");

                if (preg_match('/^([A-Za-z0-9]{4})-(\d+)$/', $search, $m)) {
                    $q->orWhere(fn ($sub) => $sub
                        ->where('serie', strtoupper($m[1]))
                        ->where('correlativo', (int) $m[2]));
                }
            });
        }

        if ($request->filled('tipo')) {
            $tipo = (string) $request->input('tipo');
            if (array_key_exists($tipo, Comprobante::NOMBRES)) {
                $query->where('tipo_documento', $tipo);
            }
        }

        if ($request->filled('estado')) {
            $estado = (string) $request->input('estado');
            if (in_array($estado, [
                Comprobante::ESTADO_ACEPTADO,
                Comprobante::ESTADO_PENDIENTE,
                Comprobante::ESTADO_RECHAZADO,
                Comprobante::ESTADO_ANULADO,
            ], true)) {
                $query->where('estado', $estado);
            }
        }

        $comprobantes = $query
            ->latest('fecha_emision')
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Comprobante $c): array => $this->formatear($c));

        $voidedPendientes = VoidedDocument::query()
            ->where('empresa_id', $empresaId)
            ->whereIn('status', [VoidedDocument::STATUS_PENDING, VoidedDocument::STATUS_PROCESSING])
            ->with(['details.comprobante:id,sucursal_id,tipo_documento,serie,correlativo'])
            ->whereHas('details.comprobante', fn ($q) => $q->where('sucursal_id', $sucursalId))
            ->latest('id')
            ->get()
            ->map(fn (VoidedDocument $v): array => [
                'id' => $v->id,
                'identifier' => $v->identifier,
                'status' => $v->status,
                'ticket_sunat' => $v->ticket_sunat,
                'attempts' => $v->attempts,
                'metodo_emision' => $v->metodo_emision,
                'comprobantes' => $v->details->map(fn (VoidedDetail $d): string => sprintf('%s-%08d', $d->serie, $d->correlativo))->values()->all(),
            ])
            ->values()
            ->all();

        return Inertia::render('facturacion/Comprobantes', [
            'comprobantes' => $comprobantes,
            'resumen' => $resumen,
            'voidedPendientes' => $voidedPendientes,
            'filters' => [
                'search' => (string) $request->input('search', ''),
                'tipo' => (string) $request->input('tipo', ''),
                'estado' => (string) $request->input('estado', ''),
                'fecha_desde' => $fechaDesde,
                'fecha_hasta' => $fechaHasta,
            ],
        ]);
    }

    public function anular(Request $request, Comprobante $comprobante): JsonResponse
    {
        $validated = $request->validate([
            'motivo' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        try {
            $resultado = $this->voided->anularComprobante($comprobante, (string) $validated['motivo']);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 422);
        }

        if (! $resultado['success']) {
            return response()->json([
                'success' => false,
                'error' => $resultado['error'] ?? 'No se pudo anular el comprobante.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'status' => $resultado['status'] ?? 'processing',
            'ticket' => $resultado['ticket'] ?? null,
            'message' => $resultado['message'] ?? 'Solicitud de anulación enviada.',
        ]);
    }

    public function consultarBaja(VoidedDocument $voidedDocument): JsonResponse
    {
        abort_unless(
            (int) $voidedDocument->empresa_id === (int) session('empresa_activa_id')
                && $voidedDocument->details()
                    ->whereHas('comprobante', fn ($q) => $q->where('sucursal_id', session('sucursal_activa_id')))
                    ->exists(),
            403,
        );

        try {
            $resultado = $this->voided->consultarTicket($voidedDocument);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 422);
        }

        return response()->json($resultado, $resultado['success'] ? 200 : 422);
    }

    public function pdf(Request $request, Comprobante $comprobante): Response
    {
        $formato = $request->query('formato') === ComprobantePdfService::FORMATO_TICKET
            ? ComprobantePdfService::FORMATO_TICKET
            : ComprobantePdfService::FORMATO_A4;

        return $this->pdf->generar($comprobante, $formato)->stream("{$comprobante->nombre_archivo}.pdf");
    }

    public function xml(Comprobante $comprobante): StreamedResponse
    {
        return $this->descargar($comprobante, 'xml', "{$comprobante->nombre_archivo}.xml");
    }

    public function cdr(Comprobante $comprobante): StreamedResponse
    {
        return $this->descargar($comprobante, 'cdr', "R-{$comprobante->nombre_archivo}.zip");
    }

    /** @return array<string, mixed> */
    private function formatear(Comprobante $c): array
    {
        /** @var VoidedDetail|null $ultimaBajaDetalle */
        $ultimaBajaDetalle = $c->voidedDetails->sortByDesc('id')->first();
        $baja = $ultimaBajaDetalle?->voidedDocument;

        $tieneXml = (bool) $c->xml_path || ($c->metodo_emision === ConfiguracionEmpresa::METODO_PSE && (bool) $c->facturalo_documento_id);
        $tieneCdr = (bool) $c->cdr_path || ($c->metodo_emision === ConfiguracionEmpresa::METODO_PSE && (bool) $c->facturalo_documento_id && in_array($c->estado, [Comprobante::ESTADO_ACEPTADO, Comprobante::ESTADO_ANULADO], true));

        return [
            'id' => $c->id,
            'tipo_documento' => $c->tipo_documento,
            'tipo_label' => $c->nombreTipo(),
            'modifica' => $c->comprobanteAfectado?->numero,
            'impedimento_anulacion' => $this->voided->impedimento($c),
            'admite_notas' => $this->notas->impedimento($c) === null,
            'serie' => $c->serie,
            'correlativo' => $c->correlativo,
            'numero' => $c->numero,
            'fecha_emision' => $c->fecha_emision->toIso8601String(),
            'moneda' => $c->moneda,
            'forma_pago' => $c->forma_pago,
            'metodo_pago' => $c->metodoPago?->nombre,
            'cliente_tipo_documento' => $c->cliente_tipo_documento,
            'cliente_numero_documento' => $c->cliente_numero_documento,
            'cliente_nombre' => $c->cliente_nombre,
            'mto_imp_venta' => (float) $c->mto_imp_venta,
            'metodo_emision' => $c->metodo_emision,
            'entorno' => $c->entorno,
            'estado' => $c->estado,
            'sunat_codigo' => $c->sunat_codigo,
            'sunat_mensaje' => $c->sunat_mensaje,
            'sunat_notas' => $c->sunat_notas ?? [],
            'hash' => $c->hash,
            'tiene_xml' => $tieneXml,
            'tiene_cdr' => $tieneCdr,
            'usuario' => $c->user?->name,
            'baja' => $baja ? [
                'id' => $baja->id,
                'identifier' => $baja->identifier,
                'status' => $baja->status,
                'ticket_sunat' => $baja->ticket_sunat,
                'error_message' => $baja->error_message,
                'motivo' => $ultimaBajaDetalle->motivo_baja,
            ] : null,
        ];
    }

    /** @param 'xml'|'cdr' $tipo */
    private function descargar(Comprobante $comprobante, string $tipo, string $nombre): StreamedResponse
    {
        $campo = "{$tipo}_path";
        $ruta = $comprobante->{$campo};

        // Por PSE la descarga pudo fallar aunque SUNAT ya hubiera aceptado el comprobante.
        if (! $ruta && $comprobante->metodo_emision === ConfiguracionEmpresa::METODO_PSE && $comprobante->empresa->configuracion) {
            $contenido = $this->pse->descargarArchivo($comprobante, $comprobante->empresa->configuracion, $tipo);

            if ($contenido !== null) {
                $ruta = "comprobantes/{$comprobante->empresa_id}/{$comprobante->entorno}/{$nombre}";
                Storage::disk('local')->put($ruta, $contenido);
                $comprobante->update([$campo => $ruta]);
            }
        }

        abort_unless($ruta && Storage::disk('local')->exists($ruta), 404, 'El archivo todavía no está disponible.');

        return Storage::disk('local')->download($ruta, $nombre);
    }
}
