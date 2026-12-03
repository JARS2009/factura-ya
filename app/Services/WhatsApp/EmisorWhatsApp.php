<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\DTOs\Facturacion\EmitirComprobanteDTO;
use App\DTOs\Facturacion\EmitirGuiaDTO;
use App\DTOs\Facturacion\EmitirNotaDTO;
use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use App\Models\GuiaRemision;
use App\Models\User;
use App\Models\WhatsappSolicitud;
use App\Services\Context\ContextService;
use App\Services\Facturacion\ComprobantePdfService;
use App\Services\Facturacion\FacturacionService;
use App\Services\Facturacion\GuiaPdfService;
use App\Services\Facturacion\GuiaRemisionService;
use App\Services\Facturacion\NotaService;
use App\Services\Facturacion\Pse\FacturaloEmisionService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Emite la solicitud que el usuario confirmó y le devuelve por WhatsApp el resultado, el PDF y
 * el XML. Cada documento pasa por su servicio, igual que desde la pantalla.
 */
class EmisorWhatsApp
{
    public function __construct(
        private readonly FacturacionService $facturacion,
        private readonly NotaService $notas,
        private readonly GuiaRemisionService $guias,
        private readonly ComprobantePdfService $pdf,
        private readonly GuiaPdfService $pdfGuia,
        private readonly FacturaloEmisionService $pse,
        private readonly ContextService $contexto,
        private readonly ConversacionWhatsApp $conversacion,
    ) {}

    public function confirmar(WhatsappSolicitud $solicitud, User $user, string $telefono): void
    {
        // Dos «SI» seguidos: solo el primero emite.
        $tomada = WhatsappSolicitud::query()
            ->whereKey($solicitud->id)
            ->vigentes()
            ->update(['expira_at' => now()]);

        if ($tomada === 0) {
            $this->conversacion->decir($user, $telefono, 'Ese documento ya no está pendiente. Envíame de nuevo lo que quieres emitir.');

            return;
        }

        $sucursal = $solicitud->sucursal()->with('empresa.configuracion')->firstOrFail();

        if (! $this->contexto->getSucursalesDisponibles($user, $sucursal->empresa_id)->contains('id', $sucursal->id)) {
            $this->fallar($solicitud, $user, $telefono, 'Ya no tienes acceso a la sucursal de este documento.');

            return;
        }

        $this->conversacion->decir($user, $telefono, '⏳ Emitiendo y enviando a SUNAT…');
        $metodo = $sucursal->empresa->configuracion->metodo_emision ?? ConfiguracionEmpresa::METODO_CERTIFICADO;
        $hoy = ['fecha_emision' => now()->toDateString()];

        try {
            $documento = match ($solicitud->tipo) {
                WhatsappSolicitud::TIPO_NOTA => $this->notas->emitir(EmitirNotaDTO::from($solicitud->datos + $hoy), $sucursal->id, $user->id, $metodo),
                WhatsappSolicitud::TIPO_GUIA => $this->guias->emitir(EmitirGuiaDTO::from($solicitud->datos), $sucursal->id, $user->id, $metodo),
                default => $this->facturacion->emitir(EmitirComprobanteDTO::from($solicitud->datos + $hoy), $sucursal->id, $user->id, $metodo),
            };
        } catch (ValidationException $e) {
            $this->fallar($solicitud, $user, $telefono, collect($e->errors())->flatten()->implode(' '));

            return;
        }

        if ($documento instanceof GuiaRemision) {
            $solicitud->update(['estado' => WhatsappSolicitud::ESTADO_EMITIDA, 'guia_remision_id' => $documento->id]);
            $this->enviarGuia($documento, $user, $telefono);

            return;
        }

        $solicitud->update(['estado' => WhatsappSolicitud::ESTADO_EMITIDA, 'comprobante_id' => $documento->id]);
        $this->enviarComprobante($documento, $user, $telefono);
    }

    public function cancelar(WhatsappSolicitud $solicitud, User $user, string $telefono): void
    {
        $solicitud->update(['estado' => WhatsappSolicitud::ESTADO_CANCELADA]);

        $this->conversacion->decir($user, $telefono, '❌ Cancelado. No se emitió nada.');
    }

    private function enviarComprobante(Comprobante $comprobante, User $user, string $telefono): void
    {
        $titulo = "*{$comprobante->nombreTipo()} {$comprobante->numero}*";
        $total = 'S/ '.number_format((float) $comprobante->mto_imp_venta, 2);
        $afecta = $comprobante->esNota() ? "\nModifica: {$comprobante->comprobanteAfectado?->numero}" : '';

        if ($comprobante->estado === Comprobante::ESTADO_RECHAZADO) {
            $this->conversacion->decir($user, $telefono, "❌ SUNAT rechazó la {$titulo}.\n{$comprobante->sunat_codigo} {$comprobante->sunat_mensaje}");

            return;
        }

        $this->conversacion->decir($user, $telefono, $comprobante->estado === Comprobante::ESTADO_ACEPTADO
            ? "✅ {$titulo} emitida y aceptada por SUNAT.{$afecta}\nCliente: {$comprobante->cliente_nombre}\nTotal: *{$total}*"
            : "⏳ {$titulo} registrada ({$total}), pero SUNAT todavía no responde. Se reintenta desde FactuNext.");

        $nombre = $comprobante->nombre_archivo;
        $this->conversacion->enviarArchivo($telefono, $this->pdf->generar($comprobante)->output(), "{$nombre}.pdf", 'application/pdf');

        if ($xml = $this->xmlComprobante($comprobante)) {
            $this->conversacion->enviarArchivo($telefono, $xml, "{$nombre}.xml", 'application/xml');
        }
    }

    private function enviarGuia(GuiaRemision $guia, User $user, string $telefono): void
    {
        $titulo = "*GUÍA DE REMISIÓN {$guia->numero}*";

        if ($guia->estado === Comprobante::ESTADO_RECHAZADO) {
            $this->conversacion->decir($user, $telefono, "❌ SUNAT rechazó la {$titulo}.\n{$guia->sunat_codigo} {$guia->sunat_mensaje}");

            return;
        }

        $this->conversacion->decir($user, $telefono, $guia->estado === Comprobante::ESTADO_ACEPTADO
            ? "✅ {$titulo} emitida y aceptada por SUNAT.\nDestinatario: {$guia->destinatario_nombre}"
            : "⏳ {$titulo} registrada, pero SUNAT todavía no responde. Se reintenta desde FactuNext.");

        $this->conversacion->enviarArchivo($telefono, $this->pdfGuia->generar($guia)->output(), "{$guia->nombre_archivo}.pdf", 'application/pdf');

        if ($guia->xml_path && Storage::disk('local')->exists($guia->xml_path)) {
            $this->conversacion->enviarArchivo($telefono, (string) Storage::disk('local')->get($guia->xml_path), "{$guia->nombre_archivo}.xml", 'application/xml');
        }
    }

    /** El XML firmado. Por PSE puede que todavía no se haya descargado. */
    private function xmlComprobante(Comprobante $comprobante): ?string
    {
        if ($comprobante->xml_path && Storage::disk('local')->exists($comprobante->xml_path)) {
            return Storage::disk('local')->get($comprobante->xml_path);
        }

        $configuracion = $comprobante->empresa?->configuracion;

        if ($comprobante->metodo_emision !== ConfiguracionEmpresa::METODO_PSE || ! $configuracion) {
            return null;
        }

        $contenido = $this->pse->descargarArchivo($comprobante, $configuracion, 'xml');

        if ($contenido === null) {
            Log::info('El XML del comprobante aún no está disponible para WhatsApp', ['comprobante_id' => $comprobante->id]);

            return null;
        }

        $ruta = "comprobantes/{$comprobante->empresa_id}/{$comprobante->entorno}/{$comprobante->nombre_archivo}.xml";
        Storage::disk('local')->put($ruta, $contenido);
        $comprobante->update(['xml_path' => $ruta]);

        return $contenido;
    }

    private function fallar(WhatsappSolicitud $solicitud, User $user, string $telefono, string $motivo): void
    {
        $solicitud->update(['estado' => WhatsappSolicitud::ESTADO_FALLIDA]);

        $this->conversacion->decir($user, $telefono, "⚠️ No se pudo emitir: {$motivo}");
    }
}
