<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facturacion;

use App\Http\Controllers\Controller;
use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use App\Models\GuiaRemision;
use App\Models\Producto;
use App\Models\Serie;
use App\Models\Sucursal;
use App\Services\Facturacion\GuiaPdfService;
use App\Services\Facturacion\GuiaRemisionService;
use App\Services\Facturacion\Pse\FacturaloClient;
use App\Services\Facturacion\Pse\FacturaloEmisionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Emisión y listado de guías de remisión, y archivos de las emitidas. */
class GuiaController extends Controller
{
    public function __construct(private readonly GuiaRemisionService $guias) {}

    public function index(Request $request): InertiaResponse
    {
        $sucursalId = (int) session('sucursal_activa_id');
        $sucursal = Sucursal::query()->with('empresa.configuracion')->findOrFail($sucursalId);
        $configuracion = $sucursal->empresa?->configuracion;
        $metodo = $configuracion->metodo_emision ?? ConfiguracionEmpresa::METODO_CERTIFICADO;
        $ruta = $metodo === ConfiguracionEmpresa::METODO_PSE ? 'facturacion.pse' : 'facturacion.certificado';

        return Inertia::render('facturacion/Guias', [
            'emision' => [
                'metodo' => $metodo,
                'entorno' => $configuracion->tipo_envio ?? ConfiguracionEmpresa::ENVIO_BETA,
                'url' => route("{$ruta}.guias", absolute: false),
                'impedimentos' => $this->guias->impedimentos($sucursal),
                'hoy' => now()->toDateString(),
                'ruc' => (string) $sucursal->empresa?->ruc,
            ],
            'origen' => [
                'ubigeo' => (string) $sucursal->ubigeo,
                'direccion' => (string) $sucursal->direccion,
                'cod_local' => $sucursal->cod_local,
            ],
            'series' => Serie::query()
                ->where('sucursal_id', $sucursalId)
                ->where('tipo_documento', Serie::TIPO_GUIA_REMISION)
                ->where('estado', 'activo')
                ->orderBy('codigo_serie')
                ->get(['id', 'codigo_serie', 'numero_actual']),
            'motivos' => collect((array) config('facturacion.guias.motivos'))
                ->map(fn (string $nombre, int|string $codigo): array => ['codigo' => str_pad((string) $codigo, 2, '0', STR_PAD_LEFT), 'nombre' => $nombre])
                ->values(),
            'resultado' => function () use ($request, $sucursalId): ?array {
                $guia = GuiaRemision::query()
                    ->where('sucursal_id', $sucursalId)
                    ->whereKey($request->session()->get('guia_emitida'))
                    ->first();

                return $guia ? $this->presentar($guia) : null;
            },
        ]);
    }

    /** Listado de las guías de la sucursal activa. */
    public function emitidas(): InertiaResponse
    {
        return Inertia::render('facturacion/GuiasEmitidas', [
            'guias' => $this->guias->listado((int) session('sucursal_activa_id'))->through($this->presentar(...)),
        ]);
    }

    /** Destinatario y bienes de una boleta o factura aceptada. La ruta exige `sucursal.owns`. */
    public function referencia(Comprobante $comprobante): JsonResponse
    {
        if ($comprobante->esNota() || $comprobante->estado !== Comprobante::ESTADO_ACEPTADO) {
            return response()->json(['message' => 'Elige una boleta o factura aceptada.'], 422);
        }

        $datos = $comprobante->datos_emision;

        return response()->json([
            'id' => $comprobante->id,
            'numero' => $comprobante->numero,
            'tipo' => $comprobante->nombreTipo(),
            'destinatario' => $datos['cliente'],
            // Los servicios no se trasladan.
            'items' => array_values(array_map(
                static fn (array $d): array => [
                    'codigo' => $d['codigo'] ?? '',
                    'descripcion' => $d['descripcion'],
                    'unidad_medida' => $d['unidad_medida'],
                    'cantidad' => $d['cantidad'],
                ],
                array_filter($datos['detalles'], static fn (array $d): bool => ! Producto::esUnidadDeServicio($d['unidad_medida'])),
            )),
        ]);
    }

    public function pdf(GuiaRemision $guia, GuiaPdfService $pdf): Response
    {
        return $pdf->generar($guia)->stream("{$guia->nombre_archivo}.pdf");
    }

    public function xml(GuiaRemision $guia, FacturaloClient $client, FacturaloEmisionService $pse): StreamedResponse
    {
        return $this->descargar($guia, 'xml', "{$guia->nombre_archivo}.xml", $client, $pse);
    }

    public function cdr(GuiaRemision $guia, FacturaloClient $client, FacturaloEmisionService $pse): StreamedResponse
    {
        return $this->descargar($guia, 'cdr', "R-{$guia->nombre_archivo}.zip", $client, $pse);
    }

    /** @param 'xml'|'cdr' $tipo */
    private function descargar(GuiaRemision $guia, string $tipo, string $nombre, FacturaloClient $client, FacturaloEmisionService $pse): StreamedResponse
    {
        $campo = "{$tipo}_path";
        $ruta = $guia->{$campo};
        $token = $guia->empresa->configuracion?->tokenFacturalo($guia->entorno);

        // Por PSE la descarga pudo fallar aunque SUNAT ya hubiera aceptado la guía.
        if (! $ruta && $guia->facturalo_documento_id && $token) {
            $contenido = $client->descargar($guia->facturalo_documento_id, $tipo, $token, 'guias');

            if ($contenido !== null) {
                $ruta = "guias/{$guia->empresa_id}/{$guia->entorno}/{$nombre}";
                Storage::disk('local')->put($ruta, $tipo === 'cdr' ? $pse->comoZip($contenido, $guia->nombre_archivo) : $contenido);
                $guia->update([$campo => $ruta]);
            }
        }

        abort_unless($ruta && Storage::disk('local')->exists($ruta), 404, 'El archivo todavía no está disponible.');

        return Storage::disk('local')->download($ruta, $nombre);
    }

    /** @return array<string, mixed> */
    private function presentar(GuiaRemision $guia): array
    {
        $base = "/facturacion/guias/{$guia->id}";
        $ruta = $guia->metodo_emision === ConfiguracionEmpresa::METODO_PSE ? 'pse' : 'certificado';

        return [
            'id' => $guia->id,
            'numero' => $guia->numero,
            'fecha' => $guia->fecha_emision->format('d/m/Y'),
            'destinatario' => $guia->destinatario_nombre,
            'motivo' => $guia->datos_emision['motivo_nombre'] ?? '',
            'estado' => $guia->estado,
            'entorno' => $guia->entorno,
            'codigo' => $guia->sunat_codigo,
            'mensaje' => $guia->sunat_mensaje,
            'notas' => $guia->sunat_notas ?? [],
            'pdf_url' => "{$base}/pdf",
            'xml_url' => $guia->xml_path ? "{$base}/xml" : null,
            'cdr_url' => $guia->cdr_path ? "{$base}/cdr" : null,
            'reintentar_url' => $guia->estado === Comprobante::ESTADO_PENDIENTE
                ? "/facturacion/{$ruta}/guias/{$guia->id}/reintentar"
                : null,
        ];
    }
}
