<?php

declare(strict_types=1);

namespace App\Services\Facturacion;

use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use App\Models\Empresa;
use App\Models\VoidedDetail;
use App\Models\VoidedDocument;
use App\Services\Facturacion\Pse\FacturaloEmisionService;
use App\Services\Facturacion\Pse\FacturaloException;
use Greenter\Model\Response\StatusResult;
use Greenter\Model\Response\SummaryResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

/**
 * Anulación ante SUNAT de boletas, facturas y sus notas:
 * - Certificado propio: facturas y sus notas por Comunicación de Baja (RA); boletas y sus notas por
 *   Resumen Diario (RC) con estado de baja. Ambos devuelven un ticket que se consulta.
 * - PSE Facturalo: POST documentos/anular (Facturalo elige RA o RC).
 *
 * La baja solo se da por hecha (o por rechazada) con una respuesta definitiva; ante la duda queda en proceso.
 */
class VoidedService
{
    /** SUNAT recibe la baja hasta 7 días calendario después de la emisión. */
    public const DIAS_PLAZO = 7;

    /** Facturalo reintenta por su cuenta unas 5 horas antes de desistir. */
    private const HORAS_ESPERA_PSE = 6;

    public function __construct(
        private readonly SunatService $sunat,
        private readonly SunatTransporte $transporte,
        private readonly FacturaloEmisionService $pse,
    ) {}

    /**
     * @return array{success: bool, status?: string, ticket?: ?string, error?: string, message?: string}
     */
    public function anularComprobante(Comprobante $comprobante, string $motivo): array
    {
        $comprobante->loadMissing(['empresa.configuracion', 'sucursal']);
        $this->validarAnulable($comprobante);

        $configuracion = $comprobante->empresa->configuracion;

        if (! $configuracion) {
            return ['success' => false, 'error' => 'La empresa no tiene configuración de facturación electrónica.'];
        }

        return $comprobante->metodo_emision === ConfiguracionEmpresa::METODO_PSE
            ? $this->enviarBajaPse($comprobante, $configuracion, trim($motivo))
            : $this->enviarBajaCertificado($comprobante, $configuracion, trim($motivo));
    }

    /**
     * Consulta el estado de una baja en proceso (SUNAT o Facturalo).
     *
     * @return array{success: bool, status?: string, error?: string, message?: string}
     */
    public function consultarTicket(VoidedDocument $voidedDocument): array
    {
        if ($voidedDocument->status === VoidedDocument::STATUS_ACCEPTED) {
            return ['success' => true, 'status' => 'accepted', 'message' => 'La baja ya fue aceptada.'];
        }

        if ($voidedDocument->status === VoidedDocument::STATUS_ERROR) {
            return ['success' => false, 'status' => 'error', 'error' => (string) $voidedDocument->error_message];
        }

        $voidedDocument->loadMissing(['empresa.configuracion', 'details.comprobante']);

        if ($voidedDocument->metodo_emision === ConfiguracionEmpresa::METODO_PSE) {
            return $this->consultarBajaPse($voidedDocument);
        }

        $empresa = $voidedDocument->empresa;
        $configuracion = $empresa->configuracion;

        if (! $configuracion || ! $voidedDocument->ticket_sunat) {
            throw new InvalidArgumentException('No hay ticket para consultar.');
        }

        $voidedDocument->increment('attempts');

        try {
            $resultado = $this->transporte->consultarTicket(
                $voidedDocument->entorno,
                $empresa->ruc.$configuracion->sol_usuario,
                (string) $configuracion->sol_clave,
                $voidedDocument->ticket_sunat,
            );
        } catch (Throwable $e) {
            Log::warning('No se pudo consultar el ticket de una baja', ['baja' => $voidedDocument->identifier, 'error' => $e->getMessage()]);

            return $this->enProceso('SUNAT no respondió. Vuelve a consultar en unos minutos.');
        }

        $status = $resultado instanceof StatusResult ? $resultado : null;
        $cdr = $status?->getCdrResponse();

        if (! $cdr) {
            // 99: SUNAT terminó de procesar y la baja tiene errores. Lo demás (98, cortes) sigue en espera.
            return $status?->getCode() === '99'
                ? $this->rechazar($voidedDocument, (string) $status->getError()?->getMessage() ?: 'SUNAT rechazó la baja.')
                : $this->enProceso('SUNAT todavía no confirma la baja. Vuelve a consultar en unos minutos.');
        }

        $codigo = (int) $cdr->getCode();

        if ($codigo >= 2000 && $codigo < 4000) {
            return $this->rechazar($voidedDocument, "{$cdr->getCode()}: {$cdr->getDescription()}");
        }

        if ($codigo !== 0 && $codigo < 4000) {
            return $this->enProceso((string) $cdr->getDescription());
        }

        $cdrPath = null;

        if ($status->getCdrZip()) {
            $cdrPath = "comprobantes/{$voidedDocument->empresa_id}/{$voidedDocument->entorno}/bajas/R-{$voidedDocument->identifier}.zip";
            Storage::disk('local')->put($cdrPath, $status->getCdrZip());
        }

        $voidedDocument->update([
            'status' => VoidedDocument::STATUS_ACCEPTED,
            'cdr_path' => $cdrPath,
            'cdr_code' => (string) $cdr->getCode(),
            'cdr_description' => $cdr->getDescription(),
            'error_message' => null,
            'processed_at' => now(),
        ]);

        $this->marcarComprobantesAnulados($voidedDocument);

        return [
            'success' => true,
            'status' => 'accepted',
            'message' => $cdr->getDescription() ?: 'Comprobante anulado correctamente ante SUNAT.',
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
            'error_message' => null,
            'processed_at' => now(),
        ]);

        $this->marcarComprobantesAnulados($voidedDocument);
    }

    /** Motivo por el que no se puede anular, o null si se puede. */
    public function impedimento(Comprobante $comprobante): ?string
    {
        if ($comprobante->estado === Comprobante::ESTADO_ANULADO) {
            return 'Este comprobante ya fue anulado ante SUNAT.';
        }

        if ($comprobante->estado !== Comprobante::ESTADO_ACEPTADO) {
            return 'El comprobante debe estar aceptado por SUNAT para poder anularlo.';
        }

        if ($comprobante->fecha_emision->copy()->startOfDay()->lt(today()->subDays(self::DIAS_PLAZO))) {
            return 'Pasaron más de '.self::DIAS_PLAZO.' días desde la emisión: corresponde una nota de crédito.';
        }

        // Sobre las relaciones cargadas: el listado las trae de una vez para todas sus filas.
        if ($comprobante->notas->contains(fn (Comprobante $nota): bool => in_array($nota->estado, [Comprobante::ESTADO_PENDIENTE, Comprobante::ESTADO_ACEPTADO], true))) {
            return 'Tiene notas de crédito o débito vigentes: anúlalas primero.';
        }

        return $comprobante->tieneBajaEnCurso() ? 'Ya existe una baja en proceso para este comprobante. Consulta su estado.' : null;
    }

    private function validarAnulable(Comprobante $comprobante): void
    {
        if ($impedimento = $this->impedimento($comprobante)) {
            throw new InvalidArgumentException($impedimento);
        }
    }

    private function registrar(Comprobante $comprobante, string $motivo, string $metodo, string $status): VoidedDocument
    {
        // Boletas y sus notas (series B) van en resumen diario; facturas y las suyas, en comunicación de baja.
        $prefijo = str_starts_with($comprobante->serie, 'B') ? 'RC' : 'RA';
        $hoy = now()->format('Y-m-d');

        return DB::transaction(function () use ($comprobante, $motivo, $metodo, $status, $prefijo, $hoy): VoidedDocument {
            // El bloqueo evita que dos bajas simultáneas tomen el mismo número del día.
            Empresa::withTrashed()->whereKey($comprobante->empresa_id)->lockForUpdate()->first();
            $this->validarAnulable($comprobante->unsetRelation('notas')->unsetRelation('voidedDetails'));

            $documento = VoidedDocument::create(VoidedDocument::generarIdentifier($comprobante->empresa_id, $comprobante->entorno, $hoy, $prefijo) + [
                'empresa_id' => $comprobante->empresa_id,
                'reference_date' => $hoy,
                'entorno' => $comprobante->entorno,
                'metodo_emision' => $metodo,
                'status' => $status,
                'total_comprobantes' => 1,
                'facturalo_documento_id' => $metodo === ConfiguracionEmpresa::METODO_PSE ? $comprobante->facturalo_documento_id : null,
                'sent_at' => $metodo === ConfiguracionEmpresa::METODO_PSE ? now() : null,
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
    }

    /** @return array{success: bool, status?: string, ticket?: ?string, error?: string, message?: string} */
    private function enviarBajaCertificado(Comprobante $comprobante, ConfiguracionEmpresa $configuracion, string $motivo): array
    {
        $faltantes = $this->sunat->faltantes($configuracion, $comprobante->sucursal, $comprobante->entorno);

        if ($faltantes !== []) {
            return ['success' => false, 'error' => implode(' ', $faltantes)];
        }

        $voidedDocument = $this->registrar($comprobante, $motivo, ConfiguracionEmpresa::METODO_CERTIFICADO, VoidedDocument::STATUS_PENDING);

        try {
            $voidedDocument->load('details');
            $documento = str_starts_with($voidedDocument->identifier, 'RC')
                ? $this->sunat->construirResumenDeBaja($voidedDocument, $comprobante, $comprobante->empresa, $comprobante->sucursal)
                : $this->sunat->construirBaja($voidedDocument, $comprobante, $comprobante->empresa, $comprobante->sucursal);
            $xml = $this->sunat->firmarBaja($documento, $configuracion);

            $xmlPath = "comprobantes/{$comprobante->empresa_id}/{$comprobante->entorno}/bajas/{$voidedDocument->identifier}.xml";
            Storage::disk('local')->put($xmlPath, $xml);
            $voidedDocument->update(['xml_path' => $xmlPath]);

            $resultado = $this->transporte->enviarResumen(
                $comprobante->entorno,
                $comprobante->empresa->ruc.$configuracion->sol_usuario,
                (string) $configuracion->sol_clave,
                $documento->getName(),
                $xml,
            );
        } catch (Throwable $e) {
            Log::error('No se pudo enviar una baja', ['baja' => $voidedDocument->identifier, 'error' => $e->getMessage()]);

            return $this->rechazar($voidedDocument, 'No se pudo enviar la baja a SUNAT. Vuelve a intentarlo.');
        }

        if (! $resultado instanceof SummaryResult || ! $resultado->isSuccess()) {
            $error = $resultado?->getError();

            return $this->rechazar($voidedDocument, trim($error?->getCode().': '.$error?->getMessage(), ': ') ?: 'SUNAT no respondió al enviar la baja.');
        }

        $ticket = $resultado->getTicket();
        $voidedDocument->update([
            'status' => VoidedDocument::STATUS_PROCESSING,
            'ticket_sunat' => $ticket,
            'sent_at' => now(),
        ]);

        return $this->consultarTicket($voidedDocument->fresh()) + ['ticket' => $ticket];
    }

    /** @return array{success: bool, status?: string, ticket?: ?string, error?: string, message?: string} */
    private function enviarBajaPse(Comprobante $comprobante, ConfiguracionEmpresa $configuracion, string $motivo): array
    {
        $voidedDocument = $this->registrar($comprobante, $motivo, ConfiguracionEmpresa::METODO_PSE, VoidedDocument::STATUS_PROCESSING);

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
            return $this->enProceso('Facturalo no respondió a tiempo. Consulta el estado de la baja en unos minutos.');
        } catch (FacturaloException $e) {
            return $e->resultadoIncierto()
                ? $this->enProceso('No se pudo confirmar la baja de inmediato. Consulta su estado.')
                : $this->rechazar($voidedDocument, $e->getMessage());
        }

        $voidedDocument->update([
            'ticket_sunat' => $respuesta['ticket'],
            'cdr_code' => $respuesta['codigo'],
            'cdr_description' => $respuesta['mensaje'],
            'facturalo_documento_id' => $respuesta['documento_id'] ?? $comprobante->facturalo_documento_id,
        ]);

        if ($respuesta['estado'] === 'ANULADA') {
            $this->confirmarBajaPse($voidedDocument, $respuesta['ticket']);

            return [
                'success' => true,
                'ticket' => $respuesta['ticket'],
                'status' => 'accepted',
                'message' => 'Comprobante anulado correctamente ante SUNAT.',
            ];
        }

        if (in_array($respuesta['estado'], ['RECHAZADA', 'BAJA_RECHAZADA'], true)) {
            return $this->rechazar($voidedDocument, trim($respuesta['codigo'].': '.$respuesta['mensaje'], ': ') ?: 'SUNAT rechazó la baja.');
        }

        return $this->enProceso('Baja enviada a SUNAT. Consulta su estado en unos minutos.') + ['ticket' => $respuesta['ticket']];
    }

    /** @return array{success: bool, status?: string, error?: string, message?: string} */
    private function consultarBajaPse(VoidedDocument $voidedDocument): array
    {
        $configuracion = $voidedDocument->empresa->configuracion;

        if (! $configuracion || ! $voidedDocument->facturalo_documento_id) {
            throw new InvalidArgumentException('La baja no tiene un documento de Facturalo asociado.');
        }

        try {
            $data = $this->pse->consultarDocumento($configuracion, $voidedDocument->entorno, $voidedDocument->facturalo_documento_id);
        } catch (ConnectionException|FacturaloException) {
            return $this->enProceso('No se pudo consultar a Facturalo. Intenta en unos minutos.');
        }

        $estado = strtoupper((string) ($data['estado'] ?? ''));
        $voidedDocument->increment('attempts');

        if ($estado === 'ANULADA') {
            $this->confirmarBajaPse($voidedDocument);

            return ['success' => true, 'status' => 'accepted', 'message' => 'Comprobante anulado correctamente ante SUNAT.'];
        }

        if ($estado === 'BAJA_RECHAZADA') {
            return $this->rechazar($voidedDocument, (string) ($data['sunat']['mensaje'] ?? 'SUNAT rechazó la baja.'));
        }

        if ($estado === 'ACEPTADA' && $voidedDocument->sent_at?->lt(now()->subHours(self::HORAS_ESPERA_PSE))) {
            return $this->rechazar($voidedDocument, 'SUNAT no registró la baja. Vuelve a intentar la anulación.');
        }

        return $this->enProceso('La baja aún está en proceso en SUNAT.');
    }

    /** @return array{success: true, status: string, message: string} */
    private function enProceso(string $mensaje): array
    {
        return ['success' => true, 'status' => 'processing', 'message' => $mensaje];
    }

    /** @return array{success: false, status: string, error: string} */
    private function rechazar(VoidedDocument $voidedDocument, string $mensaje): array
    {
        $voidedDocument->update(['status' => VoidedDocument::STATUS_ERROR, 'error_message' => mb_substr($mensaje, 0, 500)]);

        return ['success' => false, 'status' => 'error', 'error' => $mensaje];
    }

    private function marcarComprobantesAnulados(VoidedDocument $voidedDocument): void
    {
        $voidedDocument->loadMissing('details.comprobante');

        foreach ($voidedDocument->details as $detail) {
            $detail->comprobante?->update(['estado' => Comprobante::ESTADO_ANULADO]);
        }
    }
}
