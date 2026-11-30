<?php

declare(strict_types=1);

namespace App\Services\Facturacion;

use App\Models\ConfiguracionEmpresa;
use Greenter\Model\Response\BaseResult;
use Greenter\Model\Sale\Invoice;
use Greenter\Ws\Services\BillSender;
use Greenter\Ws\Services\ConsultCdrService;
use Greenter\Ws\Services\ExtService;
use Greenter\Ws\Services\SoapClient;
use Greenter\Ws\Services\SummarySender;
use Greenter\Ws\Services\SunatEndpoints;
use Greenter\Ws\Services\WsdlProvider;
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
        Invoice $comprobante,
    ): ?BaseResult {
        $servicio = new ConsultCdrService;
        $servicio->setClient($this->cliente(WsdlProvider::getConsultPath(), SunatEndpoints::FE_CONSULTA_CDR, $usuario, $clave));

        return $servicio->getStatusCdr($ruc, $comprobante->getTipoDoc(), $comprobante->getSerie(), (int) $comprobante->getCorrelativo());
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
