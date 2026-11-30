<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facturacion;

use App\Http\Controllers\Controller;
use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use App\Models\GuiaRemision;
use App\Models\VoidedDocument;
use App\Services\Facturacion\FacturacionService;
use App\Services\Facturacion\GuiaRemisionService;
use App\Services\Facturacion\Pse\FacturaloEmisionService;
use App\Services\Facturacion\Pse\FacturaloGuiaService;
use App\Services\Facturacion\VoidedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Respuestas diferidas de Facturalo. No hay sesión: se confía solo en la firma HMAC.
 * Repetir un evento no cambia nada, porque solo se actualizan comprobantes pendientes.
 */
class FacturaloWebhookController extends Controller
{
    public function __construct(
        private readonly FacturacionService $facturacion,
        private readonly FacturaloEmisionService $pse,
        private readonly VoidedService $voidedService,
        private readonly GuiaRemisionService $guias,
        private readonly FacturaloGuiaService $guiasPse,
    ) {}

    public function __invoke(Request $request, int $empresa, string $entorno): JsonResponse
    {
        $entornoLocal = $entorno === 'prod' ? ConfiguracionEmpresa::ENVIO_PRODUCCION : ConfiguracionEmpresa::ENVIO_BETA;
        $configuracion = ConfiguracionEmpresa::query()->where('empresa_id', $empresa)->first();
        $secreto = $configuracion?->webhookSecretFacturalo($entornoLocal);
        $firma = (string) $request->header('X-Facturalo-Firma');

        // La firma se calcula sobre el cuerpo crudo, antes de interpretar el JSON.
        if (! $secreto || $firma === '' || ! hash_equals(hash_hmac('sha256', $request->getContent(), $secreto), $firma)) {
            return response()->json(['message' => 'Firma inválida.'], 401);
        }

        $evento = $request->json()->all();

        if (($evento['entorno'] ?? null) !== $entorno) {
            return response()->json(['message' => 'Evento inválido.'], 422);
        }

        $tipo = (string) ($evento['evento'] ?? '');

        if ($tipo === 'guia.sunat.respuesta') {
            return $this->respuestaDeGuia($empresa, $entornoLocal, $evento, (string) $configuracion->tokenFacturalo($entornoLocal));
        }

        if (! in_array($tipo, ['documento.sunat.respuesta', 'documento.anulado', 'documento.error'], true)) {
            return response()->json(['received' => true]);
        }

        $comprobante = $this->buscarComprobante($empresa, $entornoLocal, (array) ($evento['documento'] ?? []));

        if (! $comprobante) {
            // Pudo llegar antes de guardar la respuesta síncrona: Facturalo lo reintentará.
            return response()->json(['message' => 'Documento no encontrado.'], 404);
        }

        if ($tipo === 'documento.anulado') {
            if (($evento['anulacion']['estado'] ?? null) === 'ANULADA') {
                $baja = VoidedDocument::query()
                    ->where('empresa_id', $empresa)
                    ->where('facturalo_documento_id', $comprobante->facturalo_documento_id)
                    ->latest('id')
                    ->first();

                if ($baja) {
                    $this->voidedService->confirmarBajaPse($baja, $evento['anulacion']['ticket'] ?? null);
                } else {
                    $comprobante->update(['estado' => Comprobante::ESTADO_ANULADO]);
                }
            }

            return response()->json(['received' => true]);
        }

        if ($comprobante->estado === Comprobante::ESTADO_PENDIENTE) {
            if ($tipo === 'documento.error') {
                $comprobante->update(['sunat_mensaje' => mb_substr((string) ($evento['error']['mensaje'] ?? 'Error en Facturalo.'), 0, 500)]);
            } else {
                $this->facturacion->aplicarResultado($comprobante, $this->pse->interpretar(
                    $evento,
                    '',
                    $comprobante,
                    (string) $configuracion->tokenFacturalo($entornoLocal),
                ));
            }
        }

        return response()->json(['received' => true]);
    }

    /** @param array<string, mixed> $evento */
    private function respuestaDeGuia(int $empresaId, string $entorno, array $evento, string $token): JsonResponse
    {
        $datos = (array) ($evento['guia'] ?? []);
        $base = GuiaRemision::query()
            ->where('empresa_id', $empresaId)
            ->where('entorno', $entorno)
            ->where('metodo_emision', ConfiguracionEmpresa::METODO_PSE);

        $guia = empty($datos['id']) ? null : (clone $base)->where('facturalo_documento_id', $datos['id'])->first();

        // Tras un timeout la guía pendiente todavía no conoce el id de Facturalo.
        $guia ??= isset($datos['serie'], $datos['correlativo'])
            ? $base->whereNull('facturalo_documento_id')->where('serie', $datos['serie'])->where('correlativo', (int) $datos['correlativo'])->first()
            : null;

        if (! $guia) {
            return response()->json(['message' => 'Guía no encontrada.'], 404);
        }

        if ($guia->estado === Comprobante::ESTADO_PENDIENTE) {
            $this->guias->aplicarResultado($guia, $this->guiasPse->interpretar($evento, '', $guia, $token));
        }

        return response()->json(['received' => true]);
    }

    /** @param array<string, mixed> $documento */
    private function buscarComprobante(int $empresaId, string $entorno, array $documento): ?Comprobante
    {
        $base = Comprobante::query()
            ->where('empresa_id', $empresaId)
            ->where('entorno', $entorno)
            ->where('metodo_emision', ConfiguracionEmpresa::METODO_PSE);

        if (! empty($documento['id'])) {
            if ($porId = (clone $base)->where('facturalo_documento_id', $documento['id'])->first()) {
                return $porId;
            }
        }

        if (empty($documento['serie']) || empty($documento['correlativo']) || empty($documento['tipo'])) {
            return null;
        }

        // «FACTURA», «BOLETA», «NOTA_CREDITO»…: serie y número ya distinguen el resto.
        $tipo = match (true) {
            str_contains((string) $documento['tipo'], 'CREDITO') => Comprobante::TIPO_NOTA_CREDITO,
            str_contains((string) $documento['tipo'], 'DEBITO') => Comprobante::TIPO_NOTA_DEBITO,
            $documento['tipo'] === 'FACTURA' => Comprobante::TIPO_FACTURA,
            default => Comprobante::TIPO_BOLETA,
        };

        // Tras un timeout el comprobante pendiente todavía no conoce el id de Facturalo.
        $comprobante = $base
            ->whereNull('facturalo_documento_id')
            ->where('tipo_documento', $tipo)
            ->where('serie', $documento['serie'])
            ->where('correlativo', (int) $documento['correlativo'])
            ->first();

        if ($comprobante && ! empty($documento['id'])) {
            $comprobante->update(['facturalo_documento_id' => $documento['id']]);
        }

        return $comprobante;
    }
}
