<?php

declare(strict_types=1);

namespace App\Services\Facturacion;

use App\Models\Comprobante;
use App\Models\Empresa;
use App\Traits\SunatTrait;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Support\Facades\Storage;

/** Representación impresa de boletas y facturas, igual para los dos métodos de emisión. */
class ComprobantePdfService
{
    use SunatTrait;

    public const FORMATO_A4 = 'a4';

    public const FORMATO_TICKET = 'ticket';

    /** Ancho de papel térmico de 80 mm, en puntos. */
    private const ANCHO_TICKET = 226.77;

    public function generar(Comprobante $comprobante, string $formato = self::FORMATO_A4): DomPdf
    {
        $pdf = Pdf::loadView($formato === self::FORMATO_TICKET ? 'pdf.ticket' : 'pdf.comprobante', $this->datosVista($comprobante));

        if ($formato !== self::FORMATO_TICKET) {
            return $pdf->setPaper('a4');
        }

        // Alto según el contenido, para no cortar el ticket en varias páginas.
        $alto = 430 + 34 * count($comprobante->datos_emision['detalles']) + 14 * count($comprobante->datos_emision['cuotas']);

        return $pdf->setPaper([0, 0, self::ANCHO_TICKET, $alto]);
    }

    /** @return array<string, mixed> */
    public function datosVista(Comprobante $comprobante): array
    {
        $comprobante->loadMissing(['empresa', 'sucursal', 'metodoPago', 'user']);
        $empresa = $comprobante->empresa;
        $datos = $comprobante->datos_emision;

        return [
            'comprobante' => $comprobante,
            'datos' => $datos,
            'empresa' => $empresa,
            'sucursal' => $comprobante->sucursal,
            'titulo' => $comprobante->tipo_documento === Comprobante::TIPO_BOLETA
                ? 'BOLETA DE VENTA ELECTRÓNICA'
                : $comprobante->nombreTipo().' ELECTRÓNICA',
            // En las notas: qué documento modifican y por qué.
            'modifica' => isset($datos['nota'])
                ? Comprobante::NOMBRES[$datos['nota']['tipo_afectado']].' '.$datos['nota']['numero_afectado']
                : null,
            'formaDePago' => match (true) {
                $comprobante->forma_pago === Comprobante::FORMA_CREDITO => 'Crédito',
                $comprobante->esNota() => '-',
                default => 'Contado'.($comprobante->metodoPago ? ' · '.$comprobante->metodoPago->nombre : ''),
            },
            'tipoDocumentoCliente' => match ($comprobante->cliente_tipo_documento) {
                '6' => 'RUC',
                '4' => 'CARNÉ EXT.',
                '7' => 'PASAPORTE',
                '1' => 'DNI',
                default => 'DOC.',
            },
            'simbolo' => $comprobante->moneda === 'USD' ? 'US$' : 'S/',
            'enLetras' => $this->montoEnLetras((float) $comprobante->mto_imp_venta, $comprobante->moneda),
            'aviso' => $this->aviso($comprobante),
            'hash' => $this->resolverHash($comprobante),
            'qr' => 'data:image/svg+xml;base64,'.base64_encode($this->qr($comprobante)),
            'logo' => $this->logo($empresa),
        ];
    }

    /** Contenido del código QR que exige SUNAT. */
    public function textoQr(Comprobante $comprobante): string
    {
        return implode('|', [
            $comprobante->empresa->ruc,
            $comprobante->tipo_documento,
            $comprobante->serie,
            $comprobante->correlativo,
            $comprobante->mto_igv,
            $comprobante->mto_imp_venta,
            $comprobante->fecha_emision->format('Y-m-d'),
            $comprobante->cliente_tipo_documento,
            $comprobante->cliente_numero_documento,
            $this->resolverHash($comprobante),
            '',
        ]);
    }

    private function resolverHash(Comprobante $comprobante): ?string
    {
        if ($comprobante->hash) {
            return $comprobante->hash;
        }

        if (! $comprobante->xml_path || ! Storage::disk('local')->exists($comprobante->xml_path)) {
            return null;
        }

        $xml = (string) Storage::disk('local')->get($comprobante->xml_path);
        if (preg_match('/<(?:[a-zA-Z0-9_-]+:)?DigestValue>([^<]+)<\/(?:[a-zA-Z0-9_-]+:)?DigestValue>/', $xml, $m)) {
            return trim($m[1]);
        }

        return null;
    }

    private function aviso(Comprobante $comprobante): ?string
    {
        return match (true) {
            $comprobante->estado === Comprobante::ESTADO_ANULADO => 'ANULADO: COMPROBANTE DADO DE BAJA ANTE SUNAT',
            $comprobante->estado === Comprobante::ESTADO_RECHAZADO => 'RECHAZADO: SIN VALIDEZ TRIBUTARIA',
            $comprobante->entorno !== 'produccion' => 'COMPROBANTE DE PRUEBA: SIN VALOR TRIBUTARIO',
            $comprobante->estado === Comprobante::ESTADO_PENDIENTE => 'PENDIENTE DE CONFIRMACIÓN DE SUNAT',
            default => null,
        };
    }

    private function qr(Comprobante $comprobante): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(120, 0), new SvgImageBackEnd));

        return $writer->writeString($this->textoQr($comprobante));
    }

    private function logo(Empresa $empresa): ?string
    {
        if (! $empresa->logo || ! Storage::disk('public')->exists($empresa->logo)) {
            return null;
        }

        $mime = Storage::disk('public')->mimeType($empresa->logo) ?: 'image/png';

        return "data:{$mime};base64,".base64_encode((string) Storage::disk('public')->get($empresa->logo));
    }
}
