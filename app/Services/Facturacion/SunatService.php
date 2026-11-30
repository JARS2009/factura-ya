<?php

declare(strict_types=1);

namespace App\Services\Facturacion;

use App\Contracts\EmisorComprobante;
use App\DTOs\Facturacion\ResultadoEnvio;
use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use App\Models\Empresa;
use App\Models\Sucursal;
use App\Models\VoidedDocument;
use DateTime;
use DOMDocument;
use Greenter\Model\Client\Client;
use Greenter\Model\Company\Address;
use Greenter\Model\Company\Company;
use Greenter\Model\Response\BaseResult;
use Greenter\Model\Response\BillResult;
use Greenter\Model\Response\CdrResponse;
use Greenter\Model\Response\StatusCdrResult;
use Greenter\Model\Sale\BaseSale;
use Greenter\Model\Sale\Charge;
use Greenter\Model\Sale\Cuota;
use Greenter\Model\Sale\Detraction;
use Greenter\Model\Sale\Document;
use Greenter\Model\Sale\FormaPagos\FormaPagoContado;
use Greenter\Model\Sale\FormaPagos\FormaPagoCredito;
use Greenter\Model\Sale\Invoice;
use Greenter\Model\Sale\Legend;
use Greenter\Model\Sale\Note;
use Greenter\Model\Sale\SaleDetail;
use Greenter\Model\Summary\Summary;
use Greenter\Model\Summary\SummaryDetail;
use Greenter\Model\Summary\SummaryGratuitas;
use Greenter\Model\Voided\Voided;
use Greenter\Model\Voided\VoidedDetail as GreenterVoidedDetail;
use Greenter\See;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Emisión con certificado propio: arma el XML con Greenter, lo firma y lo envía a SUNAT. */
class SunatService implements EmisorComprobante
{
    /** SUNAT ya tiene un comprobante con este número. */
    private const CODIGO_YA_REGISTRADO = 1033;

    /** El número ya se informó y quedó anulado o rechazado. */
    private const CODIGO_INFORMADO_SIN_VALIDEZ = 1032;

    public function __construct(private readonly SunatTransporte $transporte) {}

    public function faltantes(ConfiguracionEmpresa $configuracion, Sucursal $sucursal, string $entorno): array
    {
        $faltantes = [];

        if (! $configuracion->sol_usuario || ! $configuracion->sol_clave) {
            $faltantes[] = 'Falta el usuario o la clave SOL en la configuración de la empresa.';
        }

        if (! $configuracion->certificado_path) {
            $faltantes[] = 'Falta subir el certificado digital.';
        } else {
            try {
                $this->certificadoPem($configuracion);
            } catch (RuntimeException $e) {
                $faltantes[] = $e->getMessage();
            }
        }

        if (! $sucursal->direccion || ! preg_match('/^\d{6}$/', (string) $sucursal->ubigeo)) {
            $faltantes[] = "Completa la dirección y el ubigeo de 6 dígitos de la sucursal {$sucursal->nombre}.";
        }

        return $faltantes;
    }

    public function enviar(Comprobante $comprobante, ConfiguracionEmpresa $configuracion): ResultadoEnvio
    {
        $empresa = $comprobante->empresa;
        $datos = $comprobante->datos_emision;
        $invoice = isset($datos['nota'])
            ? $this->construirNota($datos, $empresa, $comprobante->sucursal)
            : $this->construirInvoice($datos, $empresa, $comprobante->sucursal);
        $xml = $this->firmar($invoice, $configuracion);
        $hash = $this->extraerHash($xml);

        $usuario = $empresa->ruc.$configuracion->sol_usuario;
        $clave = (string) $configuracion->sol_clave;

        $resultado = $this->transporte->enviar($comprobante->entorno, $usuario, $clave, $invoice->getName(), $xml);
        $error = $resultado && ! $resultado->isSuccess() ? $resultado->getError() : null;

        // Un envío anterior pudo llegar sin que recibiéramos la respuesta: se recupera su CDR.
        if ((int) $error?->getCode() === self::CODIGO_YA_REGISTRADO && $comprobante->entorno === ConfiguracionEmpresa::ENVIO_PRODUCCION) {
            $consulta = $this->transporte->consultarCdr($usuario, $clave, $empresa->ruc, $datos['tipo_doc'], $datos['serie'], (int) $datos['correlativo']);

            if ($consulta instanceof StatusCdrResult && $consulta->getCdrResponse()) {
                return $this->interpretarCdr($consulta->getCdrResponse(), $consulta->getCdrZip(), $xml, $hash);
            }
        }

        return $this->interpretar($resultado, $xml, $hash);
    }

    /** XML firmado del comprobante o la nota, sin enviarlo. */
    public function firmar(Invoice|Note $invoice, ConfiguracionEmpresa $configuracion): string
    {
        $see = new See;
        $see->setCertificate($this->certificadoPem($configuracion));

        return (string) $see->getXmlSigned($invoice);
    }

    /** Comunicación de Baja (RA): facturas y sus notas. */
    public function construirBaja(
        VoidedDocument $voidedDocument,
        Comprobante $comprobante,
        Empresa $empresa,
        Sucursal $sucursal,
    ): Voided {
        $detalles = [];

        foreach ($voidedDocument->details as $detail) {
            $detalles[] = (new GreenterVoidedDetail)
                ->setTipoDoc($detail->tipo_doc)
                ->setSerie($detail->serie)
                ->setCorrelativo((string) $detail->correlativo)
                ->setDesMotivoBaja($this->limpiar($detail->motivo_baja));
        }

        return (new Voided)
            ->setCorrelativo($voidedDocument->correlativo)
            ->setFecGeneracion(new DateTime($comprobante->fecha_emision->format('Y-m-d')))
            ->setFecComunicacion(new DateTime($voidedDocument->reference_date->format('Y-m-d')))
            ->setCompany($this->construirEmisor($empresa, $sucursal))
            ->setDetails($detalles);
    }

    /** Resumen Diario (RC) con estado de baja: SUNAT no admite boletas ni sus notas en una RA. */
    public function construirResumenDeBaja(
        VoidedDocument $voidedDocument,
        Comprobante $comprobante,
        Empresa $empresa,
        Sucursal $sucursal,
    ): Summary {
        $tipoCliente = $comprobante->cliente_tipo_documento === '0' ? '1' : $comprobante->cliente_tipo_documento;
        $detalle = (new SummaryDetail)
            ->setTipoDoc($comprobante->tipo_documento)
            ->setSerieNro("{$comprobante->serie}-{$comprobante->correlativo}")
            ->setEstado('3')
            ->setClienteTipo($tipoCliente)
            ->setClienteNro($comprobante->cliente_numero_documento)
            ->setTotal((float) $comprobante->mto_imp_venta)
            ->setMtoOperGravadas((float) $comprobante->mto_oper_gravadas)
            ->setMtoOperExoneradas((float) $comprobante->mto_oper_exoneradas)
            ->setMtoOperInafectas((float) $comprobante->mto_oper_inafectas)
            ->setMtoIGV((float) $comprobante->mto_igv)
            ->setPorcentajeIgv((float) ($comprobante->datos_emision['porcentaje_igv'] ?? 18))
            ->setMtoIcbper((float) $comprobante->mto_icbper);

        $gratuitas = (float) $comprobante->mto_oper_gratuitas;

        if ($gratuitas > 0) {
            // Desde 2027 SUNAT separa las gratuitas por afectación y retira el concepto único.
            $voidedDocument->reference_date->year >= 2027
                ? $detalle->setGratuitas((new SummaryGratuitas)->setMtoGravadas($gratuitas)->setMtoIgv((float) $comprobante->mto_igv_gratuitas))
                : $detalle->setMtoOperGratuitas($gratuitas);
        }

        $nota = $comprobante->datos_emision['nota'] ?? null;

        if ($nota) {
            $detalle->setDocReferencia((new Document)->setTipoDoc($nota['tipo_afectado'])->setNroDoc($nota['numero_afectado']));
        }

        return (new Summary)
            ->setCorrelativo($voidedDocument->correlativo)
            ->setFecGeneracion(new DateTime($comprobante->fecha_emision->format('Y-m-d')))
            ->setFecResumen(new DateTime($voidedDocument->reference_date->format('Y-m-d')))
            ->setMoneda($comprobante->moneda ?: 'PEN')
            ->setCompany($this->construirEmisor($empresa, $sucursal))
            ->setDetails([$detalle]);
    }

    /** XML firmado de la comunicación o del resumen, sin enviarlo. */
    public function firmarBaja(Voided|Summary $documento, ConfiguracionEmpresa $configuracion): string
    {
        $see = new See;
        $see->setCertificate($this->certificadoPem($configuracion));

        return (string) $see->getXmlSigned($documento);
    }

    /** @param array<string, mixed> $datos Lo que calculó FacturacionService. */
    public function construirInvoice(array $datos, Empresa $empresa, Sucursal $sucursal): Invoice
    {
        $invoice = new Invoice;
        $invoice->setTipoOperacion($datos['tipo_operacion']);
        $this->completar($invoice, $datos, $empresa, $sucursal);
        $invoice->setValorVenta($datos['valor_venta'])->setSubTotal($datos['sub_total']);

        if ($datos['forma_pago'] === Comprobante::FORMA_CREDITO) {
            $invoice
                ->setFormaPago(new FormaPagoCredito($datos['monto_neto_pendiente'], $datos['moneda']))
                ->setCuotas($this->construirCuotas($datos['cuotas']))
                ->setFecVencimiento(new DateTime($datos['fecha_vencimiento']));
        } else {
            $invoice->setFormaPago(new FormaPagoContado);
        }

        if ($datos['cargo_descuento_global']) {
            $invoice->setDescuentos([$this->construirCargo($datos['cargo_descuento_global'])]);
        }

        if ($datos['detraccion']) {
            $invoice->setDetraccion(
                (new Detraction)
                    ->setCodBienDetraccion($datos['detraccion']['codigo'])
                    ->setCodMedioPago($datos['detraccion']['medio_pago'])
                    ->setCtaBanco($datos['detraccion']['cuenta'])
                    ->setPercent($datos['detraccion']['porcentaje'])
                    ->setMount($datos['detraccion']['monto']),
            );
        }

        if ($datos['observaciones']) {
            $invoice->setObservacion($this->limpiar($datos['observaciones']));
        }
        if ($datos['orden_compra']) {
            $invoice->setCompra($datos['orden_compra']);
        }

        return $invoice;
    }

    /**
     * Nota de crédito o débito. Greenter no escribe descuentos en las notas: llegan ya
     * incorporados al valor de cada línea.
     *
     * @param  array<string, mixed>  $datos  Lo que calculó NotaService.
     */
    public function construirNota(array $datos, Empresa $empresa, Sucursal $sucursal): Note
    {
        $nota = new Note;
        $this->completar($nota, $datos, $empresa, $sucursal);
        $nota->setValorVenta($datos['valor_venta'])->setSubTotal($datos['sub_total']);
        $nota
            ->setTipDocAfectado($datos['nota']['tipo_afectado'])
            ->setNumDocfectado($datos['nota']['numero_afectado'])
            ->setCodMotivo($datos['nota']['codigo_motivo'])
            ->setDesMotivo($this->limpiar($datos['nota']['descripcion']));

        // Solo el ajuste de cuotas (motivo 13) declara forma de pago.
        if ($datos['forma_pago'] === Comprobante::FORMA_CREDITO) {
            $nota
                ->setFormaPago(new FormaPagoCredito($datos['monto_neto_pendiente'], $datos['moneda']))
                ->setCuotas($this->construirCuotas($datos['cuotas']));
        }

        return $nota;
    }

    /**
     * Cabecera, importes y líneas comunes a comprobantes y notas.
     *
     * @param  array<string, mixed>  $datos
     */
    private function completar(BaseSale $documento, array $datos, Empresa $empresa, Sucursal $sucursal): void
    {
        $documento
            ->setUblVersion('2.1')
            ->setTipoDoc($datos['tipo_doc'])
            ->setSerie($datos['serie'])
            ->setCorrelativo((string) $datos['correlativo'])
            ->setFechaEmision(new DateTime($datos['fecha_emision']))
            ->setTipoMoneda($datos['moneda'])
            ->setCompany($this->construirEmisor($empresa, $sucursal))
            ->setClient($this->construirCliente($datos['cliente']))
            ->setMtoIGV($datos['mto_igv'])
            ->setTotalImpuestos($datos['total_impuestos'])
            ->setMtoImpVenta($datos['mto_imp_venta'])
            ->setDetails(array_map($this->construirDetalle(...), $datos['detalles']))
            ->setLegends(array_map(
                static fn (array $leyenda): Legend => (new Legend)->setCode($leyenda['code'])->setValue($leyenda['value']),
                $datos['leyendas'],
            ));

        // SUNAT no admite subtotales de tributo en cero: cada base se informa solo si existe.
        if ($datos['mto_oper_gravadas'] > 0) {
            $documento->setMtoOperGravadas($datos['mto_oper_gravadas']);
        }
        if ($datos['mto_oper_exoneradas'] > 0) {
            $documento->setMtoOperExoneradas($datos['mto_oper_exoneradas']);
        }
        if ($datos['mto_oper_inafectas'] > 0) {
            $documento->setMtoOperInafectas($datos['mto_oper_inafectas']);
        }
        if ($datos['mto_oper_gratuitas'] > 0) {
            $documento->setMtoOperGratuitas($datos['mto_oper_gratuitas'])->setMtoIGVGratuitas($datos['mto_igv_gratuitas']);
        }
        if ($datos['icbper'] > 0) {
            $documento->setIcbper($datos['icbper']);
        }
    }

    /**
     * @param  array<int, array{monto: float, fecha: string}>  $cuotas
     * @return array<int, Cuota>
     */
    private function construirCuotas(array $cuotas): array
    {
        return array_map(
            static fn (array $cuota): Cuota => (new Cuota)->setMonto($cuota['monto'])->setFechaPago(new DateTime($cuota['fecha'])),
            $cuotas,
        );
    }

    /** Certificado en PEM (llave privada y certificado), venga como .pem o como .p12/.pfx. */
    public function certificadoPem(ConfiguracionEmpresa $configuracion): string
    {
        $ruta = (string) $configuracion->certificado_path;

        if (! Storage::disk('local')->exists($ruta)) {
            throw new RuntimeException('No se encontró el archivo del certificado digital: vuelve a subirlo.');
        }

        $contenido = (string) Storage::disk('local')->get($ruta);
        $clave = (string) $configuracion->certificado_password;

        if (! str_contains($contenido, '-----BEGIN')) {
            $contenido = $this->convertirP12($contenido, $clave);
        }

        $llave = openssl_pkey_get_private($contenido, $clave);

        if ($llave === false || ! preg_match('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', $contenido, $certificado)) {
            throw new RuntimeException('El certificado no contiene una llave privada legible con su contraseña.');
        }

        // El firmador necesita la llave sin contraseña; solo existe en memoria.
        openssl_pkey_export($llave, $llavePem);

        return $llavePem.$certificado[0]."\n";
    }

    private function convertirP12(string $contenido, string $clave): string
    {
        $partes = [];

        if (openssl_pkcs12_read($contenido, $partes, $clave)) {
            return $partes['pkey']."\n".$partes['cert'];
        }

        // OpenSSL 3 no abre los .p12 antiguos sin el proveedor «legacy», que PHP no expone.
        $temporal = tempnam(sys_get_temp_dir(), 'p12_');
        file_put_contents($temporal, $contenido);

        try {
            foreach ([['-legacy'], []] as $opciones) {
                $proceso = Process::env(['CERTIFICADO_CLAVE' => $clave])->run(
                    ['openssl', 'pkcs12', '-in', $temporal, '-nodes', '-passin', 'env:CERTIFICADO_CLAVE', ...$opciones],
                );

                if ($proceso->successful() && str_contains($proceso->output(), '-----BEGIN')) {
                    return $proceso->output();
                }
            }
        } finally {
            @unlink($temporal);
        }

        throw new RuntimeException('No se pudo abrir el certificado: revisa el archivo y su contraseña.');
    }

    private function interpretar(?BaseResult $resultado, string $xml, ?string $hash): ResultadoEnvio
    {
        if ($resultado === null) {
            return ResultadoEnvio::pendiente(null, 'SUNAT no respondió.', $xml, $hash);
        }

        if ($resultado instanceof BillResult && $resultado->isSuccess() && $resultado->getCdrResponse()) {
            return $this->interpretarCdr($resultado->getCdrResponse(), $resultado->getCdrZip(), $xml, $hash);
        }

        $error = $resultado->getError();
        $codigo = (string) $error?->getCode();
        $mensaje = (string) $error?->getMessage() ?: 'SUNAT no respondió.';
        $numero = (int) $codigo;

        // 2000 a 3999 son rechazos. El resto (conexión, credenciales, excepciones) se puede reintentar.
        if (($numero >= 2000 && $numero < 4000) || $numero === self::CODIGO_INFORMADO_SIN_VALIDEZ) {
            return ResultadoEnvio::rechazado($codigo, $mensaje, [], $xml, null, $hash);
        }

        return ResultadoEnvio::pendiente($codigo ?: null, $mensaje, $xml, $hash);
    }

    private function interpretarCdr(CdrResponse $cdr, ?string $cdrZip, string $xml, ?string $hash): ResultadoEnvio
    {
        $codigo = (string) $cdr->getCode();
        $numero = (int) $codigo;
        $mensaje = (string) $cdr->getDescription();
        $notas = array_values(array_map('strval', (array) $cdr->getNotes()));

        // 4000 en adelante son observaciones: el comprobante es válido.
        if ($numero === 0 || $numero >= 4000) {
            return ResultadoEnvio::aceptado($codigo, $mensaje, $notas, $xml, $cdrZip, $hash);
        }

        if ($numero >= 2000) {
            return ResultadoEnvio::rechazado($codigo, $mensaje, $notas, $xml, $cdrZip, $hash);
        }

        return ResultadoEnvio::pendiente($codigo, $mensaje, $xml, $hash);
    }

    private function construirEmisor(Empresa $empresa, Sucursal $sucursal): Company
    {
        $direccion = (new Address)
            ->setUbigueo((string) $sucursal->ubigeo)
            ->setDepartamento((string) $sucursal->departamento)
            ->setProvincia((string) $sucursal->provincia)
            ->setDistrito((string) $sucursal->distrito)
            ->setUrbanizacion($sucursal->urbanizacion ?: '-')
            ->setDireccion($this->limpiar((string) $sucursal->direccion))
            ->setCodLocal($sucursal->cod_local ?: '0000');

        return (new Company)
            ->setRuc($empresa->ruc)
            ->setRazonSocial($this->limpiar($empresa->razon_social ?: $empresa->nombre))
            ->setNombreComercial($this->limpiar($empresa->nombre))
            ->setAddress($direccion);
    }

    /** @param array{tipo_documento: string, numero_documento: string, nombre: string, direccion: string|null} $datos */
    private function construirCliente(array $datos): Client
    {
        $cliente = (new Client)
            // Sin documento se informa como DNI 00000000.
            ->setTipoDoc($datos['tipo_documento'] === '0' ? '1' : $datos['tipo_documento'])
            ->setNumDoc($datos['numero_documento'])
            ->setRznSocial($this->limpiar($datos['nombre']));

        if ($datos['direccion']) {
            $cliente->setAddress((new Address)->setDireccion($this->limpiar($datos['direccion'])));
        }

        return $cliente;
    }

    /** @param array<string, mixed> $detalle */
    private function construirDetalle(array $detalle): SaleDetail
    {
        $linea = new SaleDetail;
        $linea
            ->setCodProducto($detalle['codigo'] ?: null)
            ->setUnidad($detalle['unidad_medida'])
            ->setCantidad($detalle['cantidad'])
            ->setDescripcion($this->limpiar($detalle['descripcion']))
            ->setMtoValorUnitario($detalle['mto_valor_unitario'])
            ->setMtoBaseIgv($detalle['mto_base_igv'])
            ->setPorcentajeIgv($detalle['porcentaje_igv'])
            ->setIgv($detalle['igv'])
            ->setTipAfeIgv($detalle['tipo_afectacion_igv'])
            ->setTotalImpuestos($detalle['total_impuestos'])
            ->setMtoValorVenta($detalle['mto_valor_venta'])
            ->setMtoPrecioUnitario($detalle['mto_precio_unitario']);

        if ($detalle['gratuito']) {
            $linea->setMtoValorGratuito($detalle['mto_valor_gratuito']);
        }
        if ($detalle['impuesto_bolsa']) {
            $linea->setIcbper($detalle['icbper'])->setFactorIcbper($detalle['factor_icbper']);
        }
        if ($detalle['cargo_descuento']) {
            $linea->setDescuentos([$this->construirCargo($detalle['cargo_descuento'])]);
        }

        return $linea;
    }

    /** @param array{cod_tipo: string, monto_base: float, factor: float, monto: float} $cargo */
    private function construirCargo(array $cargo): Charge
    {
        return (new Charge)
            ->setCodTipo($cargo['cod_tipo'])
            ->setMontoBase($cargo['monto_base'])
            ->setFactor($cargo['factor'])
            ->setMonto($cargo['monto']);
    }

    /** Estos textos van dentro de CDATA: «]]>» lo cerraría antes de tiempo. */
    private function limpiar(string $texto): string
    {
        return trim(str_replace(']]>', ']] >', (string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $texto)));
    }

    private function extraerHash(string $xml): ?string
    {
        $documento = new DOMDocument;
        $documento->loadXML($xml);

        return $documento->getElementsByTagName('DigestValue')->item(0)?->textContent;
    }
}
