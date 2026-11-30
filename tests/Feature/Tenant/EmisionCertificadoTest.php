<?php

namespace Tests\Feature\Tenant;

use App\Models\Cliente;
use App\Models\Comprobante;
use App\Models\Role;
use App\Models\Serie;
use App\Models\Sucursal;
use App\Services\Facturacion\SunatTransporte;
use DOMDocument;
use DOMXPath;
use Greenter\Model\Response\BillResult;
use Greenter\Model\Response\CdrResponse;
use Greenter\Model\Response\Error;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

class EmisionCertificadoTest extends TenantTestCase
{
    use PreparaFacturacion;

    private const URL = '/facturacion/certificado/comprobantes';

    protected function setUp(): void
    {
        parent::setUp();

        // Con `npm run dev` abierto, Inertia pediría el SSR al servidor de Vite.
        config(['inertia.ssr.enabled' => false]);
        $this->prepararEmisor([
            'sol_usuario' => 'MODDATOS',
            'sol_clave' => 'moddatos',
            'certificado_path' => $this->certificadoDePrueba(),
        ]);
        $this->actuarComo($this->usuario(), $this->sucursal);
    }

    /** Sustituye la conexión con SUNAT: las pruebas nunca salen a la red. */
    private function sunatResponde(BillResult ...$respuestas): MockInterface
    {
        $transporte = $this->mock(SunatTransporte::class);
        $transporte->shouldReceive('enviar')->times(count($respuestas))->andReturn(...$respuestas);

        return $transporte;
    }

    private function aceptado(): BillResult
    {
        return (new BillResult)
            ->setSuccess(true)
            ->setCdrResponse((new CdrResponse)->setCode('0')->setDescription('El comprobante ha sido aceptado'))
            ->setCdrZip('PK-cdr');
    }

    private function falla(string $codigo, string $mensaje): BillResult
    {
        return (new BillResult)->setSuccess(false)->setError(new Error($codigo, $mensaje));
    }

    private function xml(): DOMXPath
    {
        $documento = new DOMDocument;
        $documento->loadXML((string) Storage::disk('local')->get((string) Comprobante::query()->sole()->xml_path));

        return new DOMXPath($documento);
    }

    private function valor(DOMXPath $xml, string $consulta): string
    {
        return (string) $xml->evaluate("string({$consulta})");
    }

    /** Importe del subtotal de cabecera de un tributo (1000 IGV, 9997 exonerado…). */
    private function baseDelTributo(DOMXPath $xml, string $tributo): string
    {
        return $this->valor($xml, "/*/*[local-name()='TaxTotal']/*[local-name()='TaxSubtotal'][.//*[local-name()='TaxScheme']/*[local-name()='ID']='{$tributo}']/*[local-name()='TaxableAmount']");
    }

    public function test_an_accepted_receipt_keeps_its_number_files_and_quota(): void
    {
        $this->sunatResponde($this->aceptado());

        $this->post(self::URL, $this->boleta())->assertRedirect('/facturacion/emitir')->assertSessionHasNoErrors();

        $comprobante = Comprobante::query()->sole();
        $this->assertSame(
            ['B001-00000001', 'aceptado', 'certificado', 'beta', '118.00', '18.00', '20123456789-03-B001-1'],
            [$comprobante->numero, $comprobante->estado, $comprobante->metodo_emision, $comprobante->entorno, $comprobante->mto_imp_venta, $comprobante->mto_igv, $comprobante->nombre_archivo],
        );
        $this->assertSame($this->sucursal->id, $comprobante->sucursal_id);
        $this->assertSame(2, $this->serieBoleta->fresh()->numero_actual);
        $this->assertSame(1, $this->cupoUsado());
        $this->assertNotEmpty($comprobante->hash);
        Storage::disk('local')->assertExists($comprobante->xml_path);
        Storage::disk('local')->assertExists($comprobante->cdr_path);
        $this->get('/facturacion/emitir')->assertInertia(fn (Assert $page) => $page->where('resultado.numero', 'B001-00000001'));
    }

    public function test_the_signed_xml_carries_the_issuer_the_client_and_the_amount_in_words(): void
    {
        $this->sunatResponde($this->aceptado());

        $this->post(self::URL, $this->factura())->assertSessionHasNoErrors();

        $xml = $this->xml();
        $this->assertSame('F001-1', $this->valor($xml, "/*/*[local-name()='ID']"));
        $this->assertSame('0101', $this->valor($xml, "/*/*[local-name()='InvoiceTypeCode']/@listID"));
        $this->assertSame('20601030013', $this->valor($xml, "//*[local-name()='AccountingCustomerParty']//*[local-name()='PartyIdentification']/*[local-name()='ID']"));
        $this->assertSame('220901', $this->valor($xml, "//*[local-name()='RegistrationAddress']/*[local-name()='ID']"));
        $this->assertSame('CIENTO DIECIOCHO CON 00/100 SOLES', $this->valor($xml, "/*/*[local-name()='Note'][@languageLocaleID='1000']"));
        $this->assertSame('Contado', $this->valor($xml, "/*/*[local-name()='PaymentTerms']/*[local-name()='PaymentMeansID']"));
        $this->assertNotSame('', $this->valor($xml, "//*[local-name()='SignatureValue']"));
    }

    public function test_exempt_unaffected_and_free_items_go_to_their_own_tax_subtotals(): void
    {
        $this->sunatResponde($this->aceptado());

        $this->post(self::URL, $this->factura(['items' => [
            $this->item(),
            $this->item(['tipo_afectacion_igv' => '20', 'precio_unitario' => 50]),
            $this->item(['tipo_afectacion_igv' => '30', 'precio_unitario' => 20]),
            $this->item(['precio_unitario' => 59, 'gratuito' => true]),
        ]]))->assertSessionHasNoErrors();

        $xml = $this->xml();
        $this->assertSame(
            ['100.00', '50.00', '20.00', '50.00'],
            [$this->baseDelTributo($xml, '1000'), $this->baseDelTributo($xml, '9997'), $this->baseDelTributo($xml, '9998'), $this->baseDelTributo($xml, '9996')],
        );
        $this->assertSame('188.00', $this->valor($xml, "//*[local-name()='PayableAmount']"));
        $this->assertSame('11', $this->valor($xml, "//*[local-name()='InvoiceLine'][4]//*[local-name()='TaxExemptionReasonCode']"));
        $this->assertSame('02', $this->valor($xml, "//*[local-name()='InvoiceLine'][4]//*[local-name()='PriceTypeCode']"));
    }

    public function test_a_service_receipt_declares_the_service_unit(): void
    {
        $this->sunatResponde($this->aceptado());

        $this->post(self::URL, $this->boleta(['items' => [
            $this->item(['descripcion' => 'Mantenimiento mensual', 'unidad_medida' => 'ZZ']),
        ]]))->assertSessionHasNoErrors();

        $this->assertSame('ZZ', $this->valor($this->xml(), "//*[local-name()='InvoiceLine']/*[local-name()='InvoicedQuantity']/@unitCode"));
        $this->assertStringStartsWith('%PDF', (string) $this->get('/facturacion/comprobantes/'.Comprobante::query()->sole()->id.'/pdf')->assertOk()->getContent());
    }

    public function test_a_service_cannot_carry_the_plastic_bag_tax(): void
    {
        $this->mock(SunatTransporte::class)->shouldNotReceive('enviar');

        $this->post(self::URL, $this->boleta(['items' => [
            $this->item(['unidad_medida' => 'ZZ', 'impuesto_bolsa' => true]),
        ]]))->assertSessionHasErrors('items.0.impuesto_bolsa');

        $this->assertSame(0, Comprobante::query()->count());
    }

    public function test_a_fully_free_operation_is_declared_as_such(): void
    {
        $this->sunatResponde($this->aceptado());

        $this->post(self::URL, $this->boleta(['items' => [$this->item(['gratuito' => true])]]))->assertSessionHasNoErrors();

        $xml = $this->xml();
        $this->assertSame('0.00', $this->valor($xml, "//*[local-name()='PayableAmount']"));
        $this->assertNotSame('', $this->valor($xml, "/*/*[local-name()='Note'][@languageLocaleID='1002']"));
    }

    public function test_plastic_bags_and_discounts_reach_the_xml(): void
    {
        $this->sunatResponde($this->aceptado());

        $this->post(self::URL, $this->boleta([
            'descuento_global' => 11.8,
            'items' => [
                $this->item(['descuento' => 11.8]),
                $this->item(['descripcion' => 'Bolsa', 'cantidad' => 2, 'precio_unitario' => 0.59, 'impuesto_bolsa' => true]),
            ],
        ]))->assertSessionHasNoErrors();

        $xml = $this->xml();
        $this->assertSame('1.00', $this->valor($xml, "/*/*[local-name()='TaxTotal']/*[local-name()='TaxSubtotal'][.//*[local-name()='ID']='7152']/*[local-name()='TaxAmount']"));
        $this->assertSame('0.50', $this->valor($xml, "//*[local-name()='InvoiceLine'][2]//*[local-name()='PerUnitAmount']"));
        $this->assertSame('02', $this->valor($xml, "/*/*[local-name()='AllowanceCharge']/*[local-name()='AllowanceChargeReasonCode']"));
        $this->assertSame('00', $this->valor($xml, "//*[local-name()='InvoiceLine'][1]/*[local-name()='AllowanceCharge']/*[local-name()='AllowanceChargeReasonCode']"));
        // 118 - 11.80 + 1.18 - 11.80 de descuento global + 1.00 de ICBPER.
        $this->assertSame('96.58', $this->valor($xml, "//*[local-name()='PayableAmount']"));
    }

    public function test_a_credit_invoice_with_detraction_lists_the_net_amount_in_installments(): void
    {
        $this->sunatResponde($this->aceptado());
        $vence = now()->addDays(30)->toDateString();

        $this->post(self::URL, $this->factura([
            'forma_pago' => 'credito',
            'items' => [$this->item(['unidad_medida' => 'ZZ', 'precio_unitario' => 1180])],
            'detraccion' => ['codigo' => '037', 'medio_pago' => '001', 'cuenta' => '00-123-456789', 'porcentaje' => 12],
            'cuotas' => [['monto' => 1038.4, 'fecha' => $vence]],
        ]))->assertSessionHasNoErrors();

        $xml = $this->xml();
        $this->assertSame('1001', $this->valor($xml, "/*/*[local-name()='InvoiceTypeCode']/@listID"));
        $this->assertSame('141.60', $this->valor($xml, "/*/*[local-name()='PaymentTerms'][*[local-name()='ID']='Detraccion']/*[local-name()='Amount']"));
        $this->assertSame('1038.40', $this->valor($xml, "/*/*[local-name()='PaymentTerms'][*[local-name()='PaymentMeansID']='Credito']/*[local-name()='Amount']"));
        $this->assertSame($vence, $this->valor($xml, "/*/*[local-name()='PaymentTerms'][*[local-name()='PaymentMeansID']='Cuota001']/*[local-name()='PaymentDueDate']"));
        $this->assertNotSame('', $this->valor($xml, "/*/*[local-name()='Note'][@languageLocaleID='2006']"));
        $this->assertSame('141.60', Comprobante::query()->sole()->detraccion_monto);
    }

    public function test_dollars_state_the_detraction_in_soles(): void
    {
        $this->sunatResponde($this->aceptado());

        $this->post(self::URL, $this->factura([
            'moneda' => 'USD',
            'tipo_cambio' => 3.5,
            'detraccion' => ['codigo' => '037', 'medio_pago' => '001', 'cuenta' => '00-123', 'porcentaje' => 10],
        ]))->assertSessionHasNoErrors();

        $this->assertSame('41.30', Comprobante::query()->sole()->detraccion_monto);
        $this->assertSame('USD', $this->valor($this->xml(), "/*/*[local-name()='DocumentCurrencyCode']"));
    }

    public function test_a_rejection_keeps_the_number_but_returns_the_quota(): void
    {
        $this->sunatResponde($this->falla('2800', 'El RUC del receptor no existe'));

        $this->post(self::URL, $this->factura())->assertSessionHasNoErrors();

        $comprobante = Comprobante::query()->sole();
        $this->assertSame(['rechazado', '2800'], [$comprobante->estado, $comprobante->sunat_codigo]);
        $this->assertSame(2, $this->serieFactura->fresh()->numero_actual);
        $this->assertSame(0, $this->cupoUsado());
    }

    public function test_without_an_answer_it_stays_pending_and_is_resent_with_the_same_number(): void
    {
        $this->sunatResponde($this->falla('HTTP', 'Could not connect to host'), $this->aceptado());

        $this->post(self::URL, $this->boleta())->assertSessionHasNoErrors();
        $comprobante = Comprobante::query()->sole();
        $this->assertSame('pendiente', $comprobante->estado);
        $this->assertSame(1, $this->cupoUsado());

        $this->post(self::URL."/{$comprobante->id}/reintentar")->assertSessionHasNoErrors();

        $this->assertSame(['aceptado', 'B001-00000001'], [$comprobante->fresh()->estado, $comprobante->fresh()->numero]);
        $this->assertSame(2, $this->serieBoleta->fresh()->numero_actual);
        $this->assertSame(1, $this->cupoUsado());
    }

    public function test_sending_the_same_form_twice_creates_one_document(): void
    {
        $this->sunatResponde($this->aceptado());
        $cuerpo = $this->boleta();

        $this->post(self::URL, $cuerpo);
        $this->post(self::URL, $cuerpo)->assertSessionHasNoErrors();

        $this->assertDatabaseCount('comprobantes', 1);
        $this->assertSame(1, $this->cupoUsado());
    }

    public function test_an_exhausted_quota_creates_nothing(): void
    {
        $this->sunatResponde();
        $this->tenant->update(['max_documents' => 0]);

        $this->post(self::URL, $this->boleta())->assertSessionHasErrors('limite');

        $this->assertDatabaseCount('comprobantes', 0);
        $this->assertSame(1, $this->serieBoleta->fresh()->numero_actual);
    }

    public function test_missing_configuration_does_not_burn_a_number(): void
    {
        $this->sunatResponde();
        Storage::disk('local')->delete('certificados/prueba.pem');

        $this->post(self::URL, $this->boleta())->assertSessionHasErrors('emision');

        $this->assertDatabaseCount('comprobantes', 0);
        $this->assertSame(1, $this->serieBoleta->fresh()->numero_actual);
    }

    public function test_the_certificate_route_is_closed_for_a_pse_company(): void
    {
        $this->sunatResponde();
        $this->sucursal->empresa->configuracion->update(['metodo_emision' => 'pse']);

        $this->post(self::URL, $this->boleta())->assertSessionHasErrors('emision');

        $this->assertDatabaseCount('comprobantes', 0);
    }

    public function test_the_method_cannot_change_while_documents_are_pending(): void
    {
        $this->sucursal->empresa->configuracion->update(['facturalo_empresa_id' => 'emp-1']);
        Comprobante::factory()->pendiente()->create(['sucursal_id' => $this->sucursal->id]);

        $this->post("/empresas/{$this->sucursal->empresa_id}/configuracion", ['tipo_envio' => 'beta', 'metodo_emision' => 'pse'])
            ->assertSessionHasErrors('metodo_emision');

        $this->assertSame('certificado', $this->sucursal->empresa->configuracion->fresh()->metodo_emision);
    }

    /** @param array<string, mixed> $cambios */
    #[DataProvider('emisionesInvalidas')]
    public function test_business_rules_stop_the_emission(string $tipo, array $cambios, string $campo): void
    {
        $this->sunatResponde();

        $this->post(self::URL, $tipo === 'factura' ? $this->factura($cambios) : $this->boleta($cambios))
            ->assertSessionHasErrors($campo);

        $this->assertDatabaseCount('comprobantes', 0);
        $this->assertSame(0, $this->cupoUsado());
    }

    /** @return array<string, array{string, array<string, mixed>, string}> */
    public static function emisionesInvalidas(): array
    {
        $item = ['descripcion' => 'Producto', 'unidad_medida' => 'NIU', 'cantidad' => 1, 'precio_unitario' => 800, 'tipo_afectacion_igv' => '10'];
        $dni = ['tipo_documento' => '1', 'numero_documento' => '12345678', 'nombre' => 'ANA'];

        return [
            'boleta sobre S/ 700 sin documento' => ['boleta', ['items' => [$item]], 'cliente.numero_documento'],
            'factura a un DNI' => ['factura', ['cliente' => $dni], 'cliente.tipo_documento'],
            'cuotas que no suman el total' => ['factura', ['forma_pago' => 'credito', 'cuotas' => [['monto' => 10, 'fecha' => '2999-01-01']]], 'cuotas'],
            'bolsas fraccionadas' => ['boleta', ['items' => [['cantidad' => 1.5, 'impuesto_bolsa' => true, 'precio_unitario' => 1] + $item]], 'items.0.cantidad'],
            'descuento en un ítem gratuito' => ['boleta', ['items' => [['gratuito' => true, 'descuento' => 1] + $item]], 'items.0.descuento'],
            'descuento global sin ventas gravadas' => ['boleta', ['descuento_global' => 1, 'items' => [['tipo_afectacion_igv' => '20', 'precio_unitario' => 10] + $item]], 'descuento_global'],
            'dólares sin tipo de cambio' => ['boleta', ['moneda' => 'USD'], 'tipo_cambio'],
            'fecha futura' => ['boleta', ['fecha_emision' => '2999-01-01'], 'fecha_emision'],
        ];
    }

    public function test_the_series_of_another_branch_is_rejected_and_the_branch_comes_from_the_session(): void
    {
        $this->sunatResponde($this->aceptado());
        $otra = Sucursal::factory()->create(['empresa_id' => $this->sucursal->empresa_id]);
        $ajena = $this->serie(Serie::TIPO_BOLETA, 'B002', $otra);

        $this->post(self::URL, $this->boleta(['serie_id' => $ajena->id]))->assertSessionHasErrors('serie_id');
        $this->post(self::URL, $this->boleta(['sucursal_id' => $otra->id]))->assertSessionHasNoErrors();

        $this->assertSame($this->sucursal->id, Comprobante::query()->sole()->sucursal_id);
    }

    public function test_documents_of_another_branch_are_hidden_and_their_files_forbidden(): void
    {
        $otra = Sucursal::factory()->create(['empresa_id' => $this->sucursal->empresa_id]);
        $ajeno = Comprobante::factory()->pendiente()->create(['sucursal_id' => $otra->id]);

        $this->get('/facturacion/emitir')->assertInertia(fn (Assert $page) => $page->has('pendientes', 0));
        $this->get("/facturacion/comprobantes/{$ajeno->id}/pdf")->assertForbidden();
        $this->get("/facturacion/comprobantes/{$ajeno->id}/xml")->assertForbidden();
        $this->post(self::URL."/{$ajeno->id}/reintentar")->assertForbidden();
    }

    public function test_an_operator_issues_and_registers_the_client_only_in_an_assigned_branch(): void
    {
        $this->sunatResponde($this->aceptado());
        $operador = $this->usuario(Role::OPERADOR);

        $this->actuarComo($operador, $this->sucursal)->post(self::URL, $this->factura())->assertForbidden();

        $operador->sucursales()->attach($this->sucursal->id);
        $this->actuarComo($operador, $this->sucursal)->post(self::URL, $this->factura())->assertSessionHasNoErrors();

        $this->assertSame('CLIENTE SAC', Cliente::query()->where('numero_documento', '20601030013')->value('nombre'));
        $this->getJson('/facturacion/clientes?q=cliente')->assertOk()->assertJsonPath('0.numero_documento', '20601030013');
        $this->getJson('/facturacion/productos')->assertOk();
    }

    #[DataProvider('formatosPdf')]
    public function test_the_pdf_is_generated(string $consulta): void
    {
        $this->sunatResponde($this->aceptado());
        $this->post(self::URL, $this->factura([
            'forma_pago' => 'credito',
            'cuotas' => [['monto' => 106.2, 'fecha' => '2999-01-01']],
            'detraccion' => ['codigo' => '037', 'medio_pago' => '001', 'cuenta' => '00-123', 'porcentaje' => 10],
        ]));
        $id = Comprobante::query()->sole()->id;

        $respuesta = $this->get("/facturacion/comprobantes/{$id}/pdf{$consulta}")->assertOk();

        $this->assertStringStartsWith('%PDF', (string) $respuesta->getContent());
    }

    /** @return array<string, array{string}> */
    public static function formatosPdf(): array
    {
        return ['A4' => [''], 'ticket' => ['?formato=ticket']];
    }
}
