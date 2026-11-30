<?php

declare(strict_types=1);

namespace App\Services\Facturacion\Pse;

use App\Contracts\EmisorGuia;
use App\DTOs\Facturacion\ResultadoEnvio;
use App\Models\ConfiguracionEmpresa;
use App\Models\GuiaRemision;
use App\Models\Sucursal;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;

/** Guías de remisión por el PSE Facturalo (`/guias`). */
class FacturaloGuiaService implements EmisorGuia
{
    private const ERRORES_DEFINITIVOS = [400, 422];

    public function __construct(
        private readonly FacturaloClient $client,
        private readonly FacturaloEmisionService $documentos,
    ) {}

    public function faltantes(ConfiguracionEmpresa $configuracion, Sucursal $sucursal, string $entorno): array
    {
        // Los mismos requisitos que para emitir boletas y facturas por el PSE.
        return $this->documentos->faltantes($configuracion, $sucursal, $entorno);
    }

    public function enviar(GuiaRemision $guia, ConfiguracionEmpresa $configuracion): ResultadoEnvio
    {
        $token = (string) $configuracion->tokenFacturalo($guia->entorno);

        try {
            $respuesta = $guia->facturalo_documento_id
                ? $this->client->request('GET', 'guias/'.rawurlencode($guia->facturalo_documento_id), $token)
                : $this->client->request('POST', 'guias/enviar', $token, $this->construirPayload($guia->datos_emision, $guia->sucursal), 60, [
                    'Idempotency-Key' => $guia->clave_emision,
                ]);
        } catch (ConnectionException) {
            return ResultadoEnvio::pendiente(null, 'Facturalo no respondió a tiempo. Reintentar no duplica la guía.');
        } catch (FacturaloException $e) {
            $codigo = 'PSE-'.$e->status;

            return ! $guia->facturalo_documento_id && in_array($e->status, self::ERRORES_DEFINITIVOS, true)
                ? ResultadoEnvio::rechazado($codigo, $e->getMessage())
                : ResultadoEnvio::pendiente($codigo, $e->getMessage());
        }

        return $this->interpretar((array) ($respuesta['data'] ?? []), (string) ($respuesta['message'] ?? ''), $guia, $token);
    }

    /**
     * Convierte una respuesta (o un webhook) de Facturalo en un resultado.
     *
     * @param  array<string, mixed>  $data
     */
    public function interpretar(array $data, string $mensajeRespuesta, GuiaRemision $guia, string $token): ResultadoEnvio
    {
        $sunat = is_array($data['sunat'] ?? null) ? $data['sunat'] : [];
        $estado = strtoupper((string) ($data['estado'] ?? $sunat['estado'] ?? $data['guia']['estado'] ?? ''));
        $codigo = isset($sunat['codigo']) && $sunat['codigo'] !== '' ? (string) $sunat['codigo'] : null;
        $mensaje = (string) ($sunat['mensaje'] ?? ($mensajeRespuesta !== '' ? $mensajeRespuesta : 'Guía en proceso.'));
        $id = isset($data['guia']['id']) ? (string) $data['guia']['id'] : $guia->facturalo_documento_id;
        $hash = isset($data['hash']) ? (string) $data['hash'] : null;
        $ticket = isset($sunat['ticket']) ? (string) $sunat['ticket'] : null;
        $notas = array_values(array_map(
            static fn (mixed $nota): string => is_scalar($nota) ? (string) $nota : (string) json_encode($nota),
            (array) ($sunat['notas'] ?? []),
        ));

        if ($estado === 'RECHAZADA' || ($estado === 'NO_ENVIADA' && $codigo === '1033')) {
            return ResultadoEnvio::rechazado($codigo ?? $estado, $mensaje, $notas, hash: $hash, facturaloDocumentoId: $id, ticket: $ticket);
        }

        if (! in_array($estado, ['ACEPTADA', 'OBSERVADA'], true)) {
            return ResultadoEnvio::pendiente($estado ?: $codigo, $mensaje, hash: $hash, facturaloDocumentoId: $id, ticket: $ticket);
        }

        $cdr = $id ? $this->client->descargar($id, 'cdr', $token, 'guias') : null;

        return ResultadoEnvio::aceptado(
            $codigo,
            $mensaje,
            $notas,
            xml: $id ? $this->client->descargar($id, 'xml', $token, 'guias') : null,
            cdrZip: $cdr !== null ? $this->documentos->comoZip($cdr, $guia->nombre_archivo) : null,
            hash: $hash,
            facturaloDocumentoId: $id,
            ticket: $ticket,
            contenidoQr: isset($data['cadenaQr']) ? (string) $data['cadenaQr'] : null,
        );
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function construirPayload(array $datos, Sucursal $sucursal): array
    {
        $publico = $datos['modalidad'] === '01';
        $persona = static fn (array $p): array => [
            'tipoDocumento' => $p['tipo_documento'],
            'numeroDocumento' => $p['numero_documento'],
            'denominacion' => $p['nombre'],
        ];
        $punto = static fn (array $p): array => array_filter([
            'ubigeo' => $p['ubigeo'],
            'direccion' => $p['direccion'],
            'codigoEstablecimiento' => $p['cod_local'],
        ], static fn (mixed $v): bool => $v !== null);

        $guia = [
            'fechaEmision' => CarbonImmutable::parse($datos['fecha_emision'])->toDateString(),
            'serie' => $datos['serie'],
            'correlativo' => (string) $datos['correlativo'],
            'tipoTransporte' => $datos['modalidad'],
            'motivoTraslado' => $datos['motivo'],
            'cliente' => $persona($datos['destinatario']),
            'datosTraslado' => array_filter([
                'fecha' => $datos['fecha_traslado'],
                'fechaEntregaBienes' => $publico ? $datos['fecha_entrega'] : null,
                'pesoBrutoTotal' => $datos['peso_total'],
                'pesoUnidadMedida' => 'KGM',
                'numeroBultos' => $datos['numero_bultos'],
                'indicadores' => $datos['vehiculo_m1l'] ? ['traslado_vehiculo_m1l'] : null,
            ], static fn (mixed $v): bool => $v !== null),
            'puntoPartida' => $punto($datos['partida']),
            'puntoLlegada' => $punto($datos['llegada']),
            'items' => array_map(static fn (array $item): array => array_filter([
                'codigo' => $item['codigo'],
                'descripcion' => $item['descripcion'],
                'unidadMedida' => $item['unidad_medida'],
                'cantidad' => $item['cantidad'],
            ], static fn (mixed $v): bool => $v !== null), $datos['items']),
        ];

        if ($publico) {
            $guia['datosTransportista'] = array_filter([
                'tipoDocumento' => '6',
                'numeroDocumento' => $datos['transportista']['numero_documento'],
                'denominacion' => $datos['transportista']['nombre'],
                'numeroMTC' => $datos['transportista']['numero_mtc'],
            ], static fn (mixed $v): bool => $v !== null);
        } elseif (! $datos['vehiculo_m1l']) {
            $guia['datosTransportista'] = ['numeroPlaca' => $datos['vehiculo_placa']];
            $guia['datosChofer'] = [
                'tipoDocumento' => $datos['conductor']['tipo_documento'],
                'numeroDocumento' => $datos['conductor']['numero_documento'],
                'numeroLicencia' => $datos['conductor']['licencia'],
                'nombres' => $datos['conductor']['nombres'],
                'apellidos' => $datos['conductor']['apellidos'],
            ];
        }

        if ($datos['tercero']) {
            $guia[$datos['motivo'] === '03' ? 'comprador' : 'proveedor'] = $persona($datos['tercero']);
        }

        if ($datos['motivo'] === '13') {
            $guia['descripcionMotivo'] = $datos['motivo_nombre'];
        }

        if ($datos['observaciones']) {
            $guia['observaciones'] = $datos['observaciones'];
        }

        if ($datos['documentos_relacionados'] !== []) {
            $guia['documentosRelacionados'] = array_map(static fn (array $documento): array => [
                'tipoDocumento' => $documento['tipo'],
                'numeroDocumento' => $documento['numero'],
            ], $datos['documentos_relacionados']);
        }

        return ['webhook' => false, 'guia' => $guia]
            + ($sucursal->facturalo_establecimiento_id ? ['establecimiento' => $sucursal->facturalo_establecimiento_id] : []);
    }
}
