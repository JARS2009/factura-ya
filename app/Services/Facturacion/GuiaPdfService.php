<?php

declare(strict_types=1);

namespace App\Services\Facturacion;

use App\Models\GuiaRemision;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;

/** Representación impresa de la guía de remisión. */
class GuiaPdfService
{
    public function generar(GuiaRemision $guia): DomPdf
    {
        $guia->loadMissing(['empresa', 'sucursal']);

        // SUNAT devuelve en el CDR el enlace que debe llevar el QR; hasta entonces no hay QR.
        $qr = $guia->contenido_qr
            ? 'data:image/svg+xml;base64,'.base64_encode((new Writer(new ImageRenderer(new RendererStyle(120, 0), new SvgImageBackEnd)))->writeString($guia->contenido_qr))
            : null;

        return Pdf::loadView('pdf.guia', [
            'guia' => $guia,
            'datos' => $guia->datos_emision,
            'empresa' => $guia->empresa,
            'sucursal' => $guia->sucursal,
            'qr' => $qr,
            'aviso' => match (true) {
                $guia->estado === 'rechazado' => 'RECHAZADA: SIN VALIDEZ',
                $guia->entorno !== 'produccion' => 'GUÍA DE PRUEBA: SIN VALIDEZ',
                $guia->estado === 'pendiente' => 'PENDIENTE DE CONFIRMACIÓN DE SUNAT',
                default => null,
            },
        ])->setPaper('a4');
    }
}
