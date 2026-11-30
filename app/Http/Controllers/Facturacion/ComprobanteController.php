<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facturacion;

use App\Http\Controllers\Controller;
use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use App\Services\Facturacion\ComprobantePdfService;
use App\Services\Facturacion\Pse\FacturaloEmisionService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Archivos de un comprobante emitido. Las rutas exigen `sucursal.owns`. */
class ComprobanteController extends Controller
{
    public function __construct(
        private readonly ComprobantePdfService $pdf,
        private readonly FacturaloEmisionService $pse,
    ) {}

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
