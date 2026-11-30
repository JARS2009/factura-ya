<?php

declare(strict_types=1);

namespace App\Services\Facturacion;

use App\Models\ConfiguracionEmpresa;
use Greenter\Api;
use Greenter\Api\ApiFactory;
use Greenter\Api\InMemoryStore;
use Greenter\Model\Response\BaseResult;
use Greenter\Model\Response\StatusResult;
use Greenter\Sunat\GRE\Api\AuthApi;
use Greenter\Sunat\GRE\ApiException;
use Greenter\Sunat\GRE\Configuration;
use Greenter\Ws\Services\BillSender;
use Greenter\Ws\Services\ConsultCdrService;
use Greenter\Ws\Services\ExtService;
use Greenter\Ws\Services\SoapClient;
use Greenter\Ws\Services\SummarySender;
use Greenter\Ws\Services\SunatEndpoints;
use Greenter\Ws\Services\WsdlProvider;
use GuzzleHttp\Client;
use SensitiveParameter;

/** Única clase que habla por SOAP con SUNAT. Las pruebas la sustituyen. */
class SunatTransporte
{
    /** Envía el XML firmado de una boleta o factura (sendBill). */
    public function enviar(
        string $entorno,
        string $usuario,
        #[SensitiveParameter] string $clave,
        string $nombreArchivo,
        string $xmlFirmado,
    ): ?BaseResult {
        $endpoint = $entorno === ConfiguracionEmpresa::ENVIO_PRODUCCION ? SunatEndpoints::FE_PRODUCCION : SunatEndpoints::FE_BETA;

        $sender = new BillSender;
        $sender->setClient($this->cliente(WsdlProvider::getBillPath(), $endpoint, $usuario, $clave));

        return $sender->send($nombreArchivo, $xmlFirmado);
    }

    /**
     * CDR de un comprobante que SUNAT ya tiene. SUNAT solo ofrece esta consulta en producción.
     */
    public function consultarCdr(
        string $usuario,
        #[SensitiveParameter] string $clave,
        string $ruc,
        string $tipoDocumento,
        string $serie,
        int $correlativo,
    ): ?BaseResult {
        $servicio = new ConsultCdrService;
        $servicio->setClient($this->cliente(WsdlProvider::getConsultPath(), SunatEndpoints::FE_CONSULTA_CDR, $usuario, $clave));

        return $servicio->getStatusCdr($ruc, $tipoDocumento, $serie, $correlativo);
    }

    /** Envía el XML firmado de una comunicación de baja o resumen (sendSummary). */
    public function enviarResumen(
        string $entorno,
        string $usuario,
        #[SensitiveParameter] string $clave,
        string $nombreArchivo,
        string $xmlFirmado,
    ): ?BaseResult {
        $endpoint = $entorno === ConfiguracionEmpresa::ENVIO_PRODUCCION ? SunatEndpoints::FE_PRODUCCION : SunatEndpoints::FE_BETA;

        $sender = new SummarySender;
        $sender->setClient($this->cliente(WsdlProvider::getBillPath(), $endpoint, $usuario, $clave));

        return $sender->send($nombreArchivo, $xmlFirmado);
    }

    /** Consulta el estado de un ticket devuelto por sendSummary (getStatus). */
    public function consultarTicket(
        string $entorno,
        string $usuario,
        #[SensitiveParameter] string $clave,
        string $ticket,
    ): ?BaseResult {
        $endpoint = $entorno === ConfiguracionEmpresa::ENVIO_PRODUCCION ? SunatEndpoints::FE_PRODUCCION : SunatEndpoints::FE_BETA;

        $servicio = new ExtService;
        $servicio->setClient($this->cliente(WsdlProvider::getBillPath(), $endpoint, $usuario, $clave));

        return $servicio->getStatus($ticket);
    }

    /**
     * Envía el XML firmado de una guía de remisión a la API REST de SUNAT.
     *
     * @param  array{ruc: string, usuario: string, clave: string, client_id: string, client_secret: string}  $credenciales
     *
     * @throws ApiException
     */
    public function enviarGuia(string $entorno, #[SensitiveParameter] array $credenciales, string $nombreArchivo, string $xmlFirmado): ?BaseResult
    {
        return $this->apiGuias($entorno, $credenciales)->sendXml($nombreArchivo, $xmlFirmado);
    }

    /**
     * @param  array{ruc: string, usuario: string, clave: string, client_id: string, client_secret: string}  $credenciales
     *
     * @throws ApiException
     */
    public function consultarGuia(string $entorno, #[SensitiveParameter] array $credenciales, string $ticket): StatusResult
    {
        return $this->apiGuias($entorno, $credenciales)->getStatus($ticket);
    }

    /** @param array{ruc: string, usuario: string, clave: string, client_id: string, client_secret: string} $credenciales */
    private function apiGuias(string $entorno, #[SensitiveParameter] array $credenciales): Api
    {
        $endpoints = (array) config("facturacion.guias.endpoints.{$entorno}");
        // El cliente de Greenter no pone límite de espera.
        $http = new Client(['connect_timeout' => 10, 'timeout' => (int) config('facturacion.timeout_sunat')]);
        $fabrica = new ApiFactory(
            new AuthApi($http, (new Configuration)->setHost($endpoints['auth'])),
            $http,
            new InMemoryStore,
            $endpoints['cpe'],
        );

        return (new Api($endpoints, $fabrica))
            ->setApiCredentials($credenciales['client_id'], $credenciales['client_secret'])
            ->setClaveSOL($credenciales['ruc'], $credenciales['usuario'], $credenciales['clave']);
    }

    private function cliente(string $wsdl, string $endpoint, string $usuario, #[SensitiveParameter] string $clave): SoapClient
    {
        $timeout = (int) config('facturacion.timeout_sunat');

        // El cliente SOAP usa default_socket_timeout para leer: sin límite, una SUNAT lenta cuelga la petición.
        ini_set('default_socket_timeout', (string) $timeout);

        $cliente = SoapClient::createSecure($wsdl, parameters: ['connection_timeout' => $timeout]);
        $cliente->setService($endpoint);
        $cliente->setCredentials($usuario, $clave);

        return $cliente;
    }
}
