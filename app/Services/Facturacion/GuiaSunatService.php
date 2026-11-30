<?php

declare(strict_types=1);

namespace App\Services\Facturacion;

use App\Contracts\EmisorGuia;
use App\DTOs\Facturacion\ResultadoEnvio;
use App\Models\ConfiguracionEmpresa;
use App\Models\Empresa;
use App\Models\GuiaRemision;
use App\Models\Sucursal;
use DateTime;
use DOMDocument;
use Greenter\Model\Client\Client;
use Greenter\Model\Company\Address;
use Greenter\Model\Company\Company;
use Greenter\Model\Despatch\AdditionalDoc;
use Greenter\Model\Despatch\Despatch;
use Greenter\Model\Despatch\DespatchDetail;
use Greenter\Model\Despatch\Direction;
use Greenter\Model\Despatch\Driver;
use Greenter\Model\Despatch\Shipment;
use Greenter\Model\Despatch\Transportist;
use Greenter\Model\Despatch\Vehicle;
use Greenter\Model\Response\SummaryResult;
use Greenter\See;
use Greenter\Sunat\GRE\ApiException;
use Illuminate\Support\Sleep;
use RuntimeException;

/** Guías de remisión con certificado propio: Greenter arma y firma; se envían por la API REST de SUNAT. */
class GuiaSunatService implements EmisorGuia
{
    private const M1L = 'SUNAT_Envio_IndicadorTrasladoVehiculoM1L';

    /** SUNAT suele responder el ticket en pocos segundos. */
    private const CONSULTAS_TRAS_ENVIAR = 3;

    public function __construct(
        private readonly SunatTransporte $transporte,
        private readonly SunatService $sunat,
    ) {}

    public function faltantes(ConfiguracionEmpresa $configuracion, Sucursal $sucursal, string $entorno): array
    {
        $faltantes = [];

        if (! $configuracion->sol_usuario || ! $configuracion->sol_clave) {
            $faltantes[] = 'Falta el usuario o la clave SOL en la configuración de la empresa.';
        }

        if (! $configuracion->client_id_gre || ! $configuracion->client_secret_gre) {
            $faltantes[] = 'Faltan el client_id y client_secret de la API de guías (se generan en SUNAT SOL).';
        }

        try {
            $this->sunat->certificadoPem($configuracion);
        } catch (RuntimeException $e) {
            $faltantes[] = $e->getMessage();
        }

        return $faltantes;
    }

    public function enviar(GuiaRemision $guia, ConfiguracionEmpresa $configuracion): ResultadoEnvio
    {
        $credenciales = [
            'ruc' => $guia->empresa->ruc,
            'usuario' => (string) $configuracion->sol_usuario,
            'clave' => (string) $configuracion->sol_clave,
            'client_id' => (string) $configuracion->client_id_gre,
            'client_secret' => (string) $configuracion->client_secret_gre,
        ];

        try {
            // Con ticket, SUNAT ya la recibió: solo falta su respuesta.
            if ($guia->ticket) {
                return $this->consultar($guia->entorno, $credenciales, $guia->ticket);
            }

            $despatch = $this->construir($guia->datos_emision, $guia->empresa);
            $see = new See;
            $see->setCertificate($this->sunat->certificadoPem($configuracion));
            $xml = (string) $see->getXmlSigned($despatch);
            $hash = $this->extraerHash($xml);

            $envio = $this->transporte->enviarGuia($guia->entorno, $credenciales, $despatch->getName(), $xml);

            if (! $envio instanceof SummaryResult || ! $envio->isSuccess()) {
                $error = $envio?->getError();
                $codigo = (int) $error?->getCode();
                $mensaje = (string) $error?->getMessage() ?: 'SUNAT no recibió la guía.';

                return $codigo >= 2000 && $codigo < 4000
                    ? ResultadoEnvio::rechazado((string) $codigo, $mensaje, [], $xml, null, $hash)
                    : ResultadoEnvio::pendiente($error?->getCode(), $mensaje, $xml, $hash);
            }

            $ticket = (string) $envio->getTicket();
            $respuesta = ResultadoEnvio::pendiente(null, 'Enviada a SUNAT. En validación.', $xml, $hash, ticket: $ticket);

            for ($intento = 0; $intento < self::CONSULTAS_TRAS_ENVIAR && $respuesta->estado === 'pendiente'; $intento++) {
                Sleep::for(2)->seconds();
                $respuesta = $this->consultar($guia->entorno, $credenciales, $ticket, $xml, $hash);
            }

            return $respuesta;
        } catch (ApiException) {
            // El detalle de la excepción puede traer datos de la autenticación: no se muestra.
            return ResultadoEnvio::pendiente(null, 'La API de guías de SUNAT no respondió o rechazó las credenciales. Revisa client_id, client_secret y Clave SOL.');
        }
    }

    /** @param array{ruc: string, usuario: string, clave: string, client_id: string, client_secret: string} $credenciales */
    private function consultar(string $entorno, array $credenciales, string $ticket, ?string $xml = null, ?string $hash = null): ResultadoEnvio
    {
        $estado = $this->transporte->consultarGuia($entorno, $credenciales, $ticket);
        $cdr = $estado->getCdrResponse();

        if (! $cdr) {
            $mensaje = (string) $estado->getError()?->getMessage();

            // 99: procesada con errores. 98 u otros fallos de consulta: sigue en espera.
            return $estado->getCode() === '99'
                ? ResultadoEnvio::rechazado((string) $estado->getError()?->getCode(), $mensaje ?: 'SUNAT rechazó la guía.', [], $xml, null, $hash, ticket: $ticket)
                : ResultadoEnvio::pendiente($estado->getCode(), $mensaje ?: 'SUNAT aún está procesando la guía.', $xml, $hash, ticket: $ticket);
        }

        $codigo = (int) $cdr->getCode();
        $notas = array_values(array_map('strval', (array) $cdr->getNotes()));

        if ($codigo === 0 || $codigo >= 4000) {
            return ResultadoEnvio::aceptado((string) $cdr->getCode(), (string) $cdr->getDescription(), $notas, $xml, $estado->getCdrZip(), $hash, ticket: $ticket, contenidoQr: $cdr->getReference());
        }

        return ResultadoEnvio::rechazado((string) $cdr->getCode(), (string) $cdr->getDescription(), $notas, $xml, $estado->getCdrZip(), $hash, ticket: $ticket);
    }

    /** @param array<string, mixed> $datos Lo que armó GuiaRemisionService. */
    public function construir(array $datos, Empresa $empresa): Despatch
    {
        $envio = (new Shipment)
            ->setCodTraslado($datos['motivo'])
            ->setDesTraslado($datos['motivo_nombre'])
            ->setModTraslado($datos['modalidad'])
            ->setPesoTotal($datos['peso_total'])
            ->setUndPesoTotal('KGM')
            ->setPartida($this->direccion($datos['partida'], $empresa->ruc))
            ->setLlegada($this->direccion($datos['llegada'], $empresa->ruc));

        if ($datos['numero_bultos']) {
            $envio->setNumBultos($datos['numero_bultos']);
        }

        if ($datos['modalidad'] === '01') {
            // En transporte público SUNAT pide la fecha de entrega al transportista, no la de traslado.
            $envio
                ->setFecEntregaBienes(new DateTime($datos['fecha_entrega']))
                ->setTransportista((new Transportist)
                    ->setTipoDoc('6')
                    ->setNumDoc($datos['transportista']['numero_documento'])
                    ->setRznSocial($datos['transportista']['nombre'])
                    ->setNroMtc($datos['transportista']['numero_mtc']));
        } else {
            $envio->setFecTraslado(new DateTime($datos['fecha_traslado']));

            if ($datos['vehiculo_m1l']) {
                $envio->setIndicadores([self::M1L]);
            } else {
                $envio
                    ->setVehiculo((new Vehicle)->setPlaca($datos['vehiculo_placa']))
                    ->setChoferes([(new Driver)
                        ->setTipo('Principal')
                        ->setTipoDoc($datos['conductor']['tipo_documento'])
                        ->setNroDoc($datos['conductor']['numero_documento'])
                        ->setNombres($datos['conductor']['nombres'])
                        ->setApellidos($datos['conductor']['apellidos'])
                        ->setLicencia($datos['conductor']['licencia'])]);
            }
        }

        $guia = (new Despatch)
            ->setVersion('2022')
            ->setTipoDoc('09')
            ->setSerie($datos['serie'])
            ->setCorrelativo((string) $datos['correlativo'])
            ->setFechaEmision(new DateTime($datos['fecha_emision']))
            ->setCompany((new Company)
                ->setRuc($empresa->ruc)
                ->setRazonSocial($empresa->razon_social ?: $empresa->nombre)
                ->setNombreComercial($empresa->nombre)
                ->setAddress((new Address)->setDireccion($empresa->direccion ?: $datos['partida']['direccion'])))
            ->setDestinatario($this->persona($datos['destinatario']))
            ->setEnvio($envio)
            ->setDetails(array_map(static fn (array $item): DespatchDetail => (new DespatchDetail)
                ->setCodigo($item['codigo'])
                ->setDescripcion(str_replace(']]>', ']] >', $item['descripcion']))
                ->setUnidad($item['unidad_medida'])
                ->setCantidad($item['cantidad']), $datos['items']))
            ->setAddDocs(array_map(static fn (array $documento): AdditionalDoc => (new AdditionalDoc)
                ->setTipo($documento['tipo'])
                ->setTipoDesc($documento['descripcion'])
                ->setNro($documento['numero'])
                ->setEmisor($documento['emisor']), $datos['documentos_relacionados']));

        if ($datos['observaciones']) {
            $guia->setObservacion(str_replace(']]>', ']] >', $datos['observaciones']));
        }

        if ($datos['tercero']) {
            // Motivo 03: el comprador. Motivos 02 y 07: el proveedor.
            $datos['motivo'] === '03'
                ? $guia->setComprador($this->persona($datos['tercero']))
                : $guia->setTercero($this->persona($datos['tercero']));
        }

        return $guia;
    }

    /** @param array{tipo_documento: string, numero_documento: string, nombre: string} $persona */
    private function persona(array $persona): Client
    {
        return (new Client)
            ->setTipoDoc($persona['tipo_documento'])
            ->setNumDoc($persona['numero_documento'])
            ->setRznSocial(str_replace(']]>', ']] >', $persona['nombre']));
    }

    /** @param array{ubigeo: string, direccion: string, cod_local: string|null} $punto */
    private function direccion(array $punto, string $ruc): Direction
    {
        $direccion = new Direction($punto['ubigeo'], $punto['direccion']);

        if ($punto['cod_local'] !== null) {
            $direccion->setCodLocal($punto['cod_local'])->setRuc($ruc);
        }

        return $direccion;
    }

    private function extraerHash(string $xml): ?string
    {
        $documento = new DOMDocument;
        $documento->loadXML($xml);

        return $documento->getElementsByTagName('DigestValue')->item(0)?->textContent;
    }
}
