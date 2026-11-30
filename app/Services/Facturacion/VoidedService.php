<?php

declare(strict_types=1);

namespace App\Services\Facturacion;

use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use App\Models\VoidedDetail;
use App\Models\VoidedDocument;
use App\Services\Facturacion\Pse\FacturaloEmisionService;
use App\Services\Facturacion\Pse\FacturaloException;
use Greenter\Model\Response\StatusResult;
use Greenter\Model\Response\SummaryResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Anulación de boletas y facturas ante SUNAT:
 * - Certificado propio: Comunicación de Baja (RA) con Greenter + consulta de ticket.
 * - PSE Facturalo: POST documentos/anular (Facturalo elige RA o RC según el tipo).
 */
class VoidedService
{
    public function __construct(
        private readonly SunatService $sunat,
        private readonly SunatTransporte $transporte,
        private readonly FacturaloEmisionService $pse,
    ) {}

    /**
     * @return array{success: bool, status?: string, ticket?: ?string, error?: string, message?: string, voided_document?: VoidedDocument}
     */
    public function anularComprobante(Comprobante $comprobante, string $motivo): array
    {
        $comprobante->loadMissing(['empresa.configuracion', 'sucursal']);
        $this->validarAnulable($comprobante);

        $configuracion = $comprobante->empresa?->configuracion;

        if (! $configuracion) {
            return ['success' => false, 'error' => 'La empresa no tiene configuración de facturación electrónica.'];
        }

        $motivoLimpio = trim($motivo);

        if ($comprobante->metodo_emision === ConfiguracionEmpresa::METODO_PSE) {
            return $this->enviarBajaPse($comprobante, $configuracion, $motivoLimpio);
        }

        return $this->enviarBajaCertificado($comprobante, $configuracion, $motivoLimpio);
    }

    /**
     * Consulta el estado de una baja pendiente o en proceso (SUNAT o Facturalo).
     *
     * @return array{success: bool, status?: string, error?: string, message?: string}
     */
    public function consultarTicket(VoidedDocument $voidedDocument): array
    {
        $voidedDocument->loadMissing(['empresa.configuracion', 'details.comprobante']);

        if ($voidedDocument->metodo_emision === ConfiguracionEmpresa::METODO_PSE) {
            return $this->consultarBajaPse($voidedDocument);
        }

        $empresa = $voidedDocument->empresa;
        $configuracion = $empresa?->configuracion;

        if (! $configuracion || ! $voidedDocument->ticket_sunat) {
            throw new InvalidArgumentException('No hay ticket para consultar.');
        }

        $usuario = $empresa->ruc.$configuracion->sol_usuario;
        $clave = (string) $configuracion->sol_clave;
        $resultado = $this->transporte->consultarTicket($voidedDocument->entorno, $usuario, $clave, $voidedDocument->ticket_sunat);

        $voidedDocument->increment('attempts');

        if (! $resultado instanceof StatusResult || ! $resultado->isSuccess()) {
            $error = $resultado?->getError();
            $codigo = (string) $error?->getCode();
            $mensaje = (string) $error?->getMessage() ?: 'SUNAT no respondió al consultar el ticket.';

            if (in_array($codigo, ['0127', '98'], true)) {
                return [
                    'success' => true,
                    'status' => 'processing',
                    'message' => 'El ticket aún está siendo procesado por SUNAT.',
                ];
            }

            $detalleError = trim("{$codigo}: {$mensaje}", ': ');
            $voidedDocument->update([
                'status' => VoidedDocument::STATUS_ERROR,
                'error_message' => mb_substr($detalleError, 0, 500),
            ]);

            return [
                'success' => false,
                'status' => 'error',
                'error' => $detalleError,
            ];
        }

        $cdr = $resultado->getCdrResponse();
        $cdrZip = $resultado->getCdrZip();
        $cdrPath = null;

        if ($cdrZip) {
            $cdrPath = "comprobantes/{$voidedDocument->empresa_id}/{$voidedDocument->entorno}/bajas/R-{$voidedDocument->identifier}.zip";
            Storage::disk('local')->put($cdrPath, $cdrZip);
        }

        $voidedDocument->update([
            'status' => VoidedDocument::STATUS_ACCEPTED,
            'cdr_path' => $cdrPath,
            'cdr_code' => $cdr ? (string) $cdr->getCode() : '0',
            'cdr_description' => $cdr?->getDescription(),
            'processed_at' => now(),
        ]);

        $this->marcarComprobantesAnulados($voidedDocument);

        return [
            'success' => true,
            'status' => 'accepted',
            'message' => $cdr?->getDescription() ?: 'Comprobante anulado correctamente ante SUNAT.',
        ];
    }

    /** Confirma una baja realizada por PSE; es segura ante webhooks repetidos. */
    public function confirmarBajaPse(VoidedDocument $voidedDocument, ?string $ticket = null): void
    {
        if ($voidedDocument->status === VoidedDocument::STATUS_ACCEPTED) {
            return;
        }

        $voidedDocument->update([
            'status' => VoidedDocument::STATUS_ACCEPTED,
            'ticket_sunat' => $ticket ?? $voidedDocument->ticket_sunat,
            'processed_at' => now(),
        ]);

        $this->marcarComprobantesAnulados($voidedDocument);
    }

    private function validarAnulable(Comprobante $comprobante): void
    {
        if (! in_array($comprobante->tipo_documento, [Comprobante::TIPO_FACTURA, Comprobante::TIPO_BOLETA], true)) {
            throw new InvalidArgumentException('Solo se pueden anular boletas o facturas electrónicas.');
        }

        if ($comprobante->estado === Comprobante::ESTADO_ANULADO) {
            throw new InvalidArgumentException('Este comprobante ya fue anulado ante SUNAT.');
        }

        if ($comprobante->estado !== Comprobante::ESTADO_ACEPTADO) {
            throw new InvalidArgumentException('El comprobante debe estar aceptado por SUNAT para poder anularlo.');
        }

        $bajaEnCurso = VoidedDetail::query()
            ->where('comprobante_id', $comprobante->id)
            ->whereHas('voidedDocument', fn ($q) => $q->whereIn('status', [VoidedDocument::STATUS_PENDING, VoidedDocument::STATUS_PROCESSING]))
            ->exists();

        if ($bajaEnCurso) {
            throw new InvalidArgumentException('Ya existe una comunicación de baja en proceso para este comprobante. Consulta su estado.');
        }
    }

    /**
     * @return array{success: bool, status?: string, ticket?: ?string, error?: string, message?: string, voided_document?: VoidedDocument}
     */
    private function enviarBajaPse(Comprobante $comprobante, ConfiguracionEmpresa $configuracion, string $motivo): array
    {
        $fechaHoy = now()->format('Y-m-d');
        $identifierData = VoidedDocument::generarIdentifier($comprobante->empresa_id, $comprobante->entorno, $fechaHoy);

        $voidedDocument = DB::transaction(function () use ($comprobante, $motivo, $fechaHoy, $identifierData): VoidedDocument {
            $documento = VoidedDocument::create([
                'empresa_id' => $comprobante->empresa_id,
                'identifier' => $identifierData['identifier'],
                'reference_date' => $fechaHoy,
                'correlativo' => $identifierData['correlativo'],
                'entorno' => $comprobante->entorno,
                'metodo_emision' => ConfiguracionEmpresa::METODO_PSE,
                'status' => VoidedDocument::STATUS_PROCESSING,
                'total_comprobantes' => 1,
                'facturalo_documento_id' => $comprobante->facturalo_documento_id,
                'sent_at' => now(),
            ]);

            VoidedDetail::create([
                'voided_document_id' => $documento->id,
                'comprobante_id' => $comprobante->id,
                'tipo_doc' => $comprobante->tipo_documento,
                'serie' => $comprobante->serie,
                'correlativo' => $comprobante->correlativo,
                'motivo_baja' => $motivo,
            ]);

            return $documento;
        });

        try {
            $respuesta = $this->pse->anular(
                $configuracion,
                $comprobante->entorno,
                $comprobante->tipo_documento,
                $comprobante->serie,
                (string) $comprobante->correlativo,
                $motivo,
            );
        } catch (ConnectionException) {
            return [
                'success' => true,
                'voided_document' => $voidedDocument,
                'status' => 'processing',
                'message' => 'Facturalo no respondió a tiempo. Consulta el estado de la baja en unos minutos.',
            ];
        } catch (FacturaloException $e) {
            if ($e->resultadoIncierto()) {
                return [
                    'success' => true,
                    'voided_document' => $voidedDocument,
                    'status' => 'processing',
                    'message' => 'No se pudo confirmar la baja de inmediato. Consulta su estado.',
                ];
            }

            $voidedDocument->update([
                'status' => VoidedDocument::STATUS_ERROR,
                'error_message' => mb_substr($e->getMessage(), 0, 500),
            ]);

            return ['success' => false, 'error' => $e->getMessage()];
        }

        $voidedDocument->update([
            'ticket_sunat' => $respuesta['ticket'],
            'cdr_code' => $respuesta['codigo'],
            'cdr_description' => $respuesta['mensaje'],
            'facturalo_documento_id' => $respuesta['documento_id'] ?? $comprobante->facturalo_documento_id,
        ]);

        if ($respuesta['estado'] === 'ANULADA') {
            $this->confirmarBajaPse($voidedDocument->fresh(), $respuesta['ticket']);

            return [
                'success' => true,
                'voided_document' => $voidedDocument->fresh(),
                'ticket' => $respuesta['ticket'],
                'status' => 'accepted',
                'message' => 'Comprobante anulado correctamente ante SUNAT.',
            ];
        }

        if (in_array($respuesta['estado'], ['RECHAZADA', 'BAJA_RECHAZADA'], true)) {
            $mensaje = trim(($respuesta['codigo'] ?? '').': '.$respuesta['mensaje'], ': ');
            $voidedDocument->update([
                'status' => VoidedDocument::STATUS_ERROR,
                'error_message' => mb_substr($mensaje, 0, 500),
            ]);

            return ['success' => false, 'error' => $mensaje ?: 'SUNAT rechazó la baja.'];
        }

        return [
            'success' => true,
            'voided_document' => $voidedDocument->fresh(),
            'ticket' => $respuesta['ticket'],
            'status' => 'processing',
            'message' => 'Baja enviada a SUNAT. Consulta su estado en unos minutos.',
        ];
    }

    /**
     * @return array{success: bool, status?: string, error?: string, message?: string}
     */
    private function consultarBajaPse(VoidedDocument $voidedDocument): array
    {
        if (! $voidedDocument->facturalo_documento_id) {
            throw new InvalidArgumentException('La baja no tiene un documento de Facturalo asociado.');
        }

        $configuracion = $voidedDocument->empresa->configuracion;

        if (! $configuracion) {
            throw new InvalidArgumentException('La empresa no tiene configuración de facturación electrónica.');
        }

        $data = $this->pse->consultarDocumento($configuracion, $voidedDocument->entorno, $voidedDocument->facturalo_documento_id);
        $estado = strtoupper((string) ($data['estado'] ?? ''));
        $voidedDocument->increment('attempts');

        if ($estado === 'ANULADA') {
            $this->confirmarBajaPse($voidedDocument);

            return ['success' => true, 'status' => 'accepted', 'message' => 'Comprobante anulado correctamente ante SUNAT.'];
        }

        $sinConfirmar = $estado === 'ACEPTADA' && $voidedDocument->sent_at?->lt(now()->subMinutes(10));

        if ($estado === 'BAJA_RECHAZADA' || $sinConfirmar) {
            $mensaje = $sinConfirmar
                ? 'SUNAT no registró la baja. Vuelve a intentar la anulación.'
                : (string) ($data['sunat']['mensaje'] ?? 'SUNAT rechazó la baja.');

            $voidedDocument->update([
                'status' => VoidedDocument::STATUS_ERROR,
                'error_message' => mb_substr($mensaje, 0, 500),
            ]);

            return ['success' => false, 'status' => 'error', 'error' => $mensaje];
        }

        return ['success' => true, 'status' => 'processing', 'message' => 'La baja aún está en proceso en SUNAT.'];
    }

    /**
     * @return array{success: bool, status?: string, ticket?: ?string, error?: string, message?: string, voided_document?: VoidedDocument}
     */
    private function enviarBajaCertificado(Comprobante $comprobante, ConfiguracionEmpresa $configuracion, string $motivo): array
    {
        $faltantes = $this->sunat->faltantes($configuracion, $comprobante->sucursal, $comprobante->entorno);

        if ($faltantes !== []) {
            return ['success' => false, 'error' => implode(' ', $faltantes)];
        }

        $fechaHoy = now()->format('Y-m-d');
        $identifierData = VoidedDocument::generarIdentifier($comprobante->empresa_id, $comprobante->entorno, $fechaHoy);

        $voidedDocument = DB::transaction(function () use ($comprobante, $motivo, $fechaHoy, $identifierData): VoidedDocument {
            $documento = VoidedDocument::create([
                'empresa_id' => $comprobante->empresa_id,
                'identifier' => $identifierData['identifier'],
                'reference_date' => $fechaHoy,
                'correlativo' => $identifierData['correlativo'],
                'entorno' => $comprobante->entorno,
                'metodo_emision' => ConfiguracionEmpresa::METODO_CERTIFICADO,
                'status' => VoidedDocument::STATUS_PENDING,
                'total_comprobantes' => 1,
            ]);

            VoidedDetail::create([
                'voided_document_id' => $documento->id,
                'comprobante_id' => $comprobante->id,
                'tipo_doc' => $comprobante->tipo_documento,
                'serie' => $comprobante->serie,
                'correlativo' => $comprobante->correlativo,
                'motivo_baja' => $motivo,
            ]);

            return $documento;
        });

        $voidedDocument->load('details');
        $voided = $this->sunat->construirBaja($voidedDocument, $comprobante, $comprobante->empresa, $comprobante->sucursal);
        $xmlBaja = $this->sunat->firmarBaja($voided, $configuracion);

        $xmlPath = "comprobantes/{$comprobante->empresa_id}/{$comprobante->entorno}/bajas/{$voidedDocument->identifier}.xml";
        Storage::disk('local')->put($xmlPath, $xmlBaja);
        $voidedDocument->update(['xml_path' => $xmlPath]);

        $usuario = $comprobante->empresa->ruc.$configuracion->sol_usuario;
        $clave = (string) $configuracion->sol_clave;
        $resultado = $this->transporte->enviarResumen($comprobante->entorno, $usuario, $clave, $voided->getName(), $xmlBaja);

        if (! $resultado instanceof SummaryResult || ! $resultado->isSuccess()) {
            $error = $resultado?->getError();
            $mensaje = trim(((string) $error?->getCode()).': '.((string) $error?->getMessage()), ': ') ?: 'SUNAT no respondió al enviar la baja.';

            $voidedDocument->update([
                'status' => VoidedDocument::STATUS_ERROR,
                'error_message' => mb_substr($mensaje, 0, 500),
            ]);

            return ['success' => false, 'error' => $mensaje];
        }

        $ticket = $resultado->getTicket();
        $voidedDocument->update([
            'status' => VoidedDocument::STATUS_PROCESSING,
            'ticket_sunat' => $ticket,
            'sent_at' => now(),
        ]);

        $ticketResult = $this->consultarTicket($voidedDocument->fresh());

        if (! ($ticketResult['success'] ?? false)) {
            return [
                'success' => false,
                'error' => $ticketResult['error'] ?? 'SUNAT rechazó la comunicación de baja.',
            ];
        }

        return [
            'success' => true,
            'voided_document' => $voidedDocument->fresh(),
            'ticket' => $ticket,
            'status' => $ticketResult['status'] ?? 'processing',
            'message' => $ticketResult['message'] ?? 'Comunicación de baja procesada.',
        ];
    }

    private function marcarComprobantesAnulados(VoidedDocument $voidedDocument): void
    {
        $voidedDocument->loadMissing('details.comprobante');

        foreach ($voidedDocument->details as $detail) {
            $detail->comprobante?->update([
                'estado' => Comprobante::ESTADO_ANULADO,
            ]);
        }
    }
}
