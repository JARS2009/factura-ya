<?php

declare(strict_types=1);

namespace App\Services\Facturacion\Pse;

use App\Contracts\EmisorComprobante;
use App\DTOs\Facturacion\ResultadoEnvio;
use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use App\Models\Sucursal;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
use ZipArchive;

/** Emisión por el PSE Facturalo: él calcula el XML, lo firma y lo envía a SUNAT. */
class FacturaloEmisionService implements EmisorComprobante
{
    /** Errores de la petición que no se arreglan repitiéndola: el documento no se registró. */
    private const ERRORES_DEFINITIVOS = [400, 422];

    public function __construct(private readonly FacturaloClient $client) {}

    public function faltantes(ConfiguracionEmpresa $configuracion, Sucursal $sucursal, string $entorno): array
    {
        $faltantes = [];

        if (! $configuracion->facturalo_empresa_id) {
            return ['La empresa aún no está registrada en Facturalo.'];
        }

        if (! $configuracion->tokenFacturalo($entorno)) {
            $faltantes[] = 'La empresa no tiene token de Facturalo para este entorno.';
        }

        if ($entorno === ConfiguracionEmpresa::ENVIO_PRODUCCION && ! $configuracion->pseVigente()) {
            $faltantes[] = 'El Alta PSE no está vigente: producción solo desde su fecha de inicio.';
        }

        // Sin establecimiento, Facturalo atribuiría la venta al principal.
        if (! $sucursal->es_principal && ! $sucursal->facturalo_establecimiento_id) {
            $faltantes[] = "La sucursal {$sucursal->nombre} no está en Facturalo: sincroniza desde la ficha de la empresa.";
        }

        return $faltantes;
    }

    public function enviar(Comprobante $comprobante, ConfiguracionEmpresa $configuracion): ResultadoEnvio
    {
        $token = (string) $configuracion->tokenFacturalo($comprobante->entorno);

        try {
            // Si Facturalo ya tiene el documento, se consulta en lugar de reenviarlo.
            $respuesta = $comprobante->facturalo_documento_id
                ? $this->client->request('GET', 'documentos/'.rawurlencode($comprobante->facturalo_documento_id), $token)
                : $this->client->request('POST', 'documentos/enviar', $token, $this->construirPayload($comprobante->datos_emision, $comprobante->sucursal), 30, [
                    'Idempotency-Key' => $comprobante->clave_emision,
                ]);
        } catch (ConnectionException) {
            return ResultadoEnvio::pendiente(null, 'Facturalo no respondió a tiempo. Reintentar no duplica el comprobante.');
        } catch (FacturaloException $e) {
            $codigo = 'PSE-'.$e->status;

            return ! $comprobante->facturalo_documento_id && in_array($e->status, self::ERRORES_DEFINITIVOS, true)
                ? ResultadoEnvio::rechazado($codigo, $e->getMessage())
                : ResultadoEnvio::pendiente($codigo, $e->getMessage());
        }

        return $this->interpretar((array) ($respuesta['data'] ?? []), (string) ($respuesta['message'] ?? ''), $comprobante, $token);
    }

    /**
     * Convierte una respuesta (o un webhook) de Facturalo en un resultado.
     *
     * @param  array<string, mixed>  $data
     */
    public function interpretar(array $data, string $mensajeRespuesta, Comprobante $comprobante, string $token): ResultadoEnvio
    {
        $sunat = is_array($data['sunat'] ?? null) ? $data['sunat'] : [];
        $estado = strtoupper((string) ($data['estado'] ?? $sunat['estado'] ?? $data['documento']['estado'] ?? ''));
        $codigo = isset($sunat['codigo']) && $sunat['codigo'] !== '' ? (string) $sunat['codigo'] : null;
        $mensaje = (string) ($sunat['mensaje'] ?? ($mensajeRespuesta !== '' ? $mensajeRespuesta : 'Comprobante en proceso.'));
        $documentoId = isset($data['documento']['id']) ? (string) $data['documento']['id'] : $comprobante->facturalo_documento_id;
        $hash = isset($data['hash']) ? (string) $data['hash'] : null;
        $notas = array_values(array_map(
            static fn (mixed $nota): string => is_scalar($nota) ? (string) $nota : (string) json_encode($nota),
            (array) ($sunat['notas'] ?? []),
        ));

        if ($estado === 'RECHAZADA' || ($estado === 'NO_ENVIADA' && $codigo === '1033')) {
            return ResultadoEnvio::rechazado($codigo ?? $estado, $mensaje, $notas, hash: $hash, facturaloDocumentoId: $documentoId);
        }

        if (! in_array($estado, ['ACEPTADA', 'OBSERVADA'], true)) {
            return ResultadoEnvio::pendiente(
                $estado ?: $codigo,
                $estado === 'PENDIENTE_RESUMEN' ? 'La boleta espera el resumen diario de Facturalo.' : $mensaje,
                hash: $hash,
                facturaloDocumentoId: $documentoId,
            );
        }

        $diferencia = $this->diferenciaDeTotal((string) ($data['cadenaQr'] ?? ''), $comprobante);

        if ($diferencia !== null) {
            $notas[] = $diferencia;
        }

        $cdr = $documentoId ? $this->client->descargar($documentoId, 'cdr', $token) : null;

        return ResultadoEnvio::aceptado(
            $codigo,
            $mensaje,
            $notas,
            xml: $documentoId ? $this->client->descargar($documentoId, 'xml', $token) : null,
            cdrZip: $cdr !== null ? $this->comoZip($cdr, $comprobante->nombre_archivo) : null,
            hash: $hash,
            facturaloDocumentoId: $documentoId,
        );
    }

    /**
     * XML o CDR que no se pudo bajar al emitir.
     *
     * @param  'xml'|'cdr'  $tipo
     */
    public function descargarArchivo(Comprobante $comprobante, ConfiguracionEmpresa $configuracion, string $tipo): ?string
    {
        $token = $configuracion->tokenFacturalo($comprobante->entorno);

        if (! $token || ! $comprobante->facturalo_documento_id) {
            return null;
        }

        $contenido = $this->client->descargar($comprobante->facturalo_documento_id, $tipo, $token);

        return $contenido !== null && $tipo === 'cdr' ? $this->comoZip($contenido, $comprobante->nombre_archivo) : $contenido;
    }

    /**
     * Solicita la baja del comprobante; Facturalo elige RA o RC según el tipo.
     *
     * @return array{estado: string, documento_id: ?string, ticket: ?string, codigo: ?string, mensaje: string}
     */
    public function anular(
        ConfiguracionEmpresa $configuracion,
        string $entorno,
        string $tipoDoc,
        string $serie,
        string $correlativo,
        string $motivo,
    ): array {
        $token = $configuracion->tokenFacturalo($entorno)
            ?? throw new FacturaloException('La empresa no tiene token de Facturalo para este entorno.');

        $respuesta = $this->client->request('POST', 'documentos/anular', $token, [
            'documento' => [
                'tipoComprobante' => $tipoDoc,
                'serie' => $serie,
                'correlativo' => $correlativo,
                'motivo' => $motivo,
            ],
        ]);

        $data = is_array($respuesta['data'] ?? null) ? $respuesta['data'] : [];

        return [
            'estado' => strtoupper((string) ($data['estado'] ?? 'EN_PROCESO')),
            'documento_id' => isset($data['documento']['id']) ? (string) $data['documento']['id'] : null,
            'ticket' => isset($data['sunat']['ticket']) ? (string) $data['sunat']['ticket'] : null,
            'codigo' => isset($data['sunat']['codigo']) ? (string) $data['sunat']['codigo'] : null,
            'mensaje' => (string) ($data['sunat']['mensaje'] ?? $respuesta['message'] ?? ''),
        ];
    }

    /** @return array<string, mixed> */
    public function consultarDocumento(ConfiguracionEmpresa $configuracion, string $entorno, string $documentoId): array
    {
        $token = $configuracion->tokenFacturalo($entorno)
            ?? throw new FacturaloException('La empresa no tiene token de Facturalo para este entorno.');

        $respuesta = $this->client->request('GET', 'documentos/'.rawurlencode($documentoId), $token);

        return is_array($respuesta['data'] ?? null) ? $respuesta['data'] : [];
    }

    /**
     * @param  array<string, mixed>  $datos  Lo que calculó FacturacionService.
     * @return array<string, mixed>
     */
    public function construirPayload(array $datos, Sucursal $sucursal): array
    {
        $documento = [
            'sunatTransaccion' => $datos['tipo_operacion'],
            'tipoComprobante' => $datos['tipo_doc'],
            'serie' => $datos['serie'],
            'correlativo' => (string) $datos['correlativo'],
            'fechaEmision' => CarbonImmutable::parse($datos['fecha_emision'])->toDateString(),
            'formaPago' => $datos['forma_pago'] === Comprobante::FORMA_CREDITO ? 'CREDITO' : 'CONTADO',
            'moneda' => $datos['moneda'],
            // Siempre se envía: si no, Facturalo usa la tasa que tenga configurada la empresa allí.
            'porcentajeIgv' => $datos['porcentaje_igv'],
            'cliente' => $this->construirCliente($datos['cliente']),
            'items' => array_map($this->construirItem(...), $datos['nota']['detalles_referencia'] ?? $datos['detalles']),
        ];

        if (isset($datos['nota'])) {
            $nota = $datos['nota'];
            $esCredito = $datos['tipo_doc'] === Comprobante::TIPO_NOTA_CREDITO;
            $documento['nota'] = [
                'documentoQueSeModifica' => Comprobante::NOMBRES[$nota['tipo_afectado']],
                'documentoQueSeModificaSerie' => $nota['serie_afectado'],
                'documentoQueSeModificaCorrelativo' => (string) $nota['correlativo_afectado'],
                $esCredito ? 'tipoDeNotaDeCredito' : 'tipoDeNotaDeDebito' => $nota['codigo_motivo'],
                'sustento' => $nota['descripcion'],
            ];
        }

        if ($datos['forma_pago'] === Comprobante::FORMA_CREDITO) {
            $documento['fechaVencimiento'] = $datos['fecha_vencimiento'];
            $documento['cuotas'] = [];

            foreach (array_values($datos['cuotas']) as $indice => $cuota) {
                $documento['cuotas'][] = [
                    'numero' => sprintf('Cuota%03d', $indice + 1),
                    'monto' => $cuota['monto'],
                    'fechaPago' => $cuota['fecha'],
                ];
            }
        }

        if ($datos['detraccion']) {
            $documento['detraccion'] = [
                'tipo' => $datos['detraccion']['codigo'],
                'medioPago' => $datos['detraccion']['medio_pago'],
                'ctaBanco' => $datos['detraccion']['cuenta'],
                'porcentaje' => $datos['detraccion']['porcentaje'],
                'monto' => $datos['detraccion']['monto'],
            ];
        }

        $documento += array_filter([
            'tipoCambio' => $datos['tipo_cambio'],
            'descuentoGlobal' => $datos['mto_descuento_global'] > 0 ? $datos['mto_descuento_global'] : null,
            'observaciones' => $datos['observaciones'],
            'ordenCompra' => $datos['orden_compra'],
        ], static fn (mixed $valor): bool => $valor !== null && $valor !== '');

        $body = ['webhook' => false, 'documento' => $documento];

        if ($sucursal->facturalo_establecimiento_id) {
            $body['establecimiento'] = $sucursal->facturalo_establecimiento_id;
        }

        return $body;
    }

    /**
     * @param  array{tipo_documento: string, numero_documento: string, nombre: string, direccion: string|null}  $cliente
     * @return array<string, string>
     */
    private function construirCliente(array $cliente): array
    {
        $resultado = [
            'tipoDocumento' => $cliente['tipo_documento'],
            'numeroDocumento' => $cliente['numero_documento'],
            'denominacion' => $cliente['nombre'],
        ];

        if ($cliente['direccion'] || $cliente['tipo_documento'] === '6') {
            $resultado['direccion'] = $cliente['direccion'] ?: '-';
        }

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $detalle
     * @return array<string, mixed>
     */
    private function construirItem(array $detalle): array
    {
        $item = [
            'unidadMedida' => $detalle['unidad_medida'],
            'descripcion' => $detalle['descripcion'],
            'cantidad' => $detalle['cantidad'],
            'precioUnitario' => $detalle['precio_unitario'],
            'tipoIgv' => $detalle['tipo_afectacion_igv'],
        ];

        if ($detalle['codigo']) {
            $item['codigo'] = $detalle['codigo'];
        }
        if ($detalle['descuento'] > 0) {
            $item['descuento'] = $detalle['descuento'];
        }
        if ($detalle['impuesto_bolsa']) {
            $item['impuestoBolsa'] = true;
        }

        return $item;
    }

    /** Facturalo calcula por su cuenta: se avisa si su total no es el que se mostró al usuario. */
    private function diferenciaDeTotal(string $cadenaQr, Comprobante $comprobante): ?string
    {
        $partes = array_map('trim', explode('|', $cadenaQr));

        if (! isset($partes[5]) || ! is_numeric($partes[5]) || abs((float) $partes[5] - (float) $comprobante->mto_imp_venta) < 0.01) {
            return null;
        }

        Log::warning('Total de Facturalo distinto al total local', [
            'comprobante' => $comprobante->nombre_archivo,
            'total_facturalo' => (float) $partes[5],
            'total_local' => (float) $comprobante->mto_imp_venta,
        ]);

        return "Facturalo registró un total de {$partes[5]} y aquí se calculó {$comprobante->mto_imp_venta}. Revisa el comprobante.";
    }

    /** El CDR se guarda como ZIP, igual que el de SUNAT; si llega el XML suelto, se empaqueta. */
    public function comoZip(string $contenido, string $nombreArchivo): string
    {
        if (str_starts_with($contenido, "PK\x03\x04")) {
            return $contenido;
        }

        $temporal = (string) tempnam(sys_get_temp_dir(), 'cdr_');

        try {
            $zip = new ZipArchive;
            $zip->open($temporal, ZipArchive::OVERWRITE);
            $zip->addFromString("R-{$nombreArchivo}.xml", $contenido);
            $zip->close();

            return (string) file_get_contents($temporal);
        } finally {
            @unlink($temporal);
        }
    }
}
