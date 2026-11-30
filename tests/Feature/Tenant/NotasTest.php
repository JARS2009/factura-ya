<?php

namespace Tests\Feature\Tenant;

use App\Models\Comprobante;
use App\Models\Serie;
use App\Models\Sucursal;
use App\Services\Facturacion\SunatTransporte;
use DOMDocument;
use DOMXPath;
use Greenter\Model\Response\BillResult;
use Greenter\Model\Response\CdrResponse;
use Greenter\Model\Response\Error;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

class NotasTest extends TenantTestCase
{
    use PreparaFacturacion;

    private const URL = '/facturacion/certificado/notas';

    private Serie $serieCredito;

    private Serie $serieDebito;

    protected function setUp(): void
    {
        parent::setUp();

        config(['inertia.ssr.enabled' => false]);
        $this->prepararEmisor([
            'sol_usuario' => 'MODDATOS',
            'sol_clave' => 'moddatos',
            'certificado_path' => $this->certificadoDePrueba(),
        ]);
        $this->serieCredito = $this->serie(Serie::TIPO_NOTA_CREDITO, 'FC01');
        $this->serieDebito = $this->serie(Serie::TIPO_NOTA_DEBITO, 'FD01');
        $this->actuarComo($this->usuario(), $this->sucursal);
    }

    private function aceptado(): BillResult
    {
        return (new BillResult)->setSuccess(true)->setCdrResponse((new CdrResponse)->setCode('0')->setDescription('Aceptada'))->setCdrZip('PK-cdr');
    }

    private function sunatAcepta(): void
    {
        $this->mock(SunatTransporte::class)->shouldReceive('enviar')->andReturn($this->aceptado());
    }

    /** @param array<string, mixed> $cambios */
    private function facturaEmitida(array $cambios = []): Comprobante
    {
        $this->post('/facturacion/certificado/comprobantes', $this->factura($cambios))->assertSessionHasNoErrors();

        return Comprobante::query()->where('tipo_documento', '01')->latest('id')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function nota(Comprobante $afectado, array $cambios = []): array
    {
        return array_replace([
            'clave_emision' => (string) Str::uuid(),
            'tipo_documento' => '07',
            'comprobante_id' => $afectado->id,
            'serie_id' => $this->serieCredito->id,
            'fecha_emision' => now()->toDateString(),
            'motivo_codigo' => '01',
            'motivo_descripcion' => 'Anulación de la operación',
        ], $cambios);
    }

    private function xml(Comprobante $comprobante): DOMXPath
    {
        $documento = new DOMDocument;
        $documento->loadXML((string) Storage::disk('local')->get((string) $comprobante->xml_path));

        return new DOMXPath($documento);
    }

    private function valor(DOMXPath $xml, string $consulta): string
    {
        return (string) $xml->evaluate("string({$consulta})");
    }

    public function test_the_reference_loads_the_lines_as_they_were_charged(): void
    {
        $this->sunatAcepta();
        $factura = $this->facturaEmitida(['descuento_global' => 11.8, 'items' => [$this->item(['cantidad' => 2]), $this->item(['precio_unitario' => 59])]]);

        $respuesta = $this->getJson("/facturacion/notas/referencia/{$factura->id}")->assertOk();

        // El descuento global se reparte en proporción: 236 y 59 sobre 295.
        $respuesta->assertJsonPath('lineas.0.descuento', 9.44)->assertJsonPath('lineas.1.descuento', 2.36);
        $respuesta->assertJsonPath('disponible', 283.2)->assertJsonPath('cliente.numero_documento', '20601030013');
        $this->getJson('/facturacion/notas/buscar?q=F001-1')->assertJsonPath('0.id', $factura->id);
    }

    public function test_a_total_credit_note_copies_the_invoice_and_does_not_use_quota(): void
    {
        $this->sunatAcepta();
        $factura = $this->facturaEmitida(['descuento_global' => 11.8, 'items' => [
            $this->item(['cantidad' => 2]),
            $this->item(['descripcion' => 'Bolsa', 'cantidad' => 2, 'precio_unitario' => 0.59, 'impuesto_bolsa' => true]),
        ]]);

        $this->post(self::URL, $this->nota($factura))->assertSessionHasNoErrors()->assertRedirect('/facturacion/notas');

        $nota = Comprobante::query()->where('tipo_documento', '07')->sole();
        $this->assertSame(['aceptado', 'FC01', $factura->id, $factura->mto_imp_venta], [$nota->estado, $nota->serie, $nota->comprobante_afectado_id, $nota->mto_imp_venta]);
        $this->assertSame(1, $this->cupoUsado());

        $xml = $this->xml($nota);
        $this->assertSame('CreditNote', $xml->document->documentElement?->localName);
        $this->assertSame('F001-1', $this->valor($xml, "//*[local-name()='BillingReference']//*[local-name()='ID']"));
        $this->assertSame('01', $this->valor($xml, "//*[local-name()='DiscrepancyResponse']/*[local-name()='ResponseCode']"));
        $this->assertSame($factura->mto_imp_venta, $this->valor($xml, "//*[local-name()='PayableAmount']"));
        $this->assertSame('', $this->valor($xml, "//*[local-name()='AllowanceCharge']"));
        $this->assertStringStartsWith('%PDF', (string) $this->get("/facturacion/comprobantes/{$nota->id}/pdf")->assertOk()->getContent());
    }

    public function test_partial_credit_notes_cannot_exceed_the_invoice_total(): void
    {
        $this->sunatAcepta();
        $factura = $this->facturaEmitida(['items' => [$this->item(['cantidad' => 2])]]);
        $devolver = fn (int $cantidad): array => $this->nota($factura, [
            'motivo_codigo' => '07',
            'items' => [$this->item(['cantidad' => $cantidad])],
        ]);

        $this->post(self::URL, $devolver(1))->assertSessionHasNoErrors();
        $this->post(self::URL, $devolver(2))->assertSessionHasErrors('items');
        $this->post(self::URL, $devolver(1))->assertSessionHasNoErrors();

        $this->assertSame(2, Comprobante::query()->where('tipo_documento', '07')->count());
        $this->getJson("/facturacion/notas/referencia/{$factura->id}")->assertJsonPath('disponible', 0);
    }

    public function test_a_debit_note_declares_no_rate_on_untaxed_lines(): void
    {
        $this->sunatAcepta();
        $factura = $this->facturaEmitida();

        $this->post(self::URL, $this->nota($factura, [
            'tipo_documento' => '08',
            'serie_id' => $this->serieDebito->id,
            'motivo_codigo' => '01',
            'motivo_descripcion' => 'Mora',
            'items' => [$this->item(['descripcion' => 'Intereses', 'precio_unitario' => 10, 'tipo_afectacion_igv' => '30'])],
        ]))->assertSessionHasNoErrors();

        $xml = $this->xml(Comprobante::query()->where('tipo_documento', '08')->sole());
        $this->assertSame('DebitNote', $xml->document->documentElement?->localName);
        $this->assertSame('0', $this->valor($xml, "//*[local-name()='DebitNoteLine']//*[local-name()='Percent']"));
        $this->assertSame('10.00', $this->valor($xml, "//*[local-name()='PayableAmount']"));
    }

    public function test_the_installment_adjustment_goes_with_a_zero_total_and_the_new_schedule(): void
    {
        $this->sunatAcepta();
        $vence = now()->addDays(30)->toDateString();
        $factura = $this->facturaEmitida(['forma_pago' => 'credito', 'cuotas' => [['monto' => 118, 'fecha' => $vence]]]);
        $nuevas = [['monto' => 59, 'fecha' => $vence], ['monto' => 59, 'fecha' => now()->addDays(60)->toDateString()]];

        $this->post(self::URL, $this->nota($factura, ['motivo_codigo' => '13', 'motivo_descripcion' => 'Nuevo cronograma', 'cuotas' => $nuevas]))
            ->assertSessionHasNoErrors();

        $xml = $this->xml(Comprobante::query()->where('tipo_documento', '07')->sole());
        $this->assertSame('0.00', $this->valor($xml, "//*[local-name()='PayableAmount']"));
        $this->assertSame('118.00', $this->valor($xml, "/*/*[local-name()='PaymentTerms'][*[local-name()='PaymentMeansID']='Credito']/*[local-name()='Amount']"));
        $this->assertSame('59.00', $this->valor($xml, "/*/*[local-name()='PaymentTerms'][*[local-name()='PaymentMeansID']='Cuota002']/*[local-name()='Amount']"));
    }

    public function test_a_rejected_note_does_not_return_quota_it_never_used(): void
    {
        $transporte = $this->mock(SunatTransporte::class);
        $transporte->shouldReceive('enviar')->andReturn(
            $this->aceptado(),
            (new BillResult)->setSuccess(false)->setError(new Error('2800', 'Rechazada')),
        );
        $factura = $this->facturaEmitida();

        $this->post(self::URL, $this->nota($factura));

        $this->assertSame('rechazado', Comprobante::query()->where('tipo_documento', '07')->value('estado'));
        $this->assertSame(1, $this->cupoUsado());
    }

    /** @param array<string, mixed> $cambios */
    #[DataProvider('notasInvalidas')]
    public function test_note_rules_stop_the_emission(array $cambios, string $campo): void
    {
        $this->sunatAcepta();
        $this->post('/facturacion/certificado/comprobantes', $this->boleta());
        $boleta = Comprobante::query()->where('tipo_documento', '03')->sole();

        // La serie FC01 no vale para una boleta: las suyas empiezan con B.
        $serie = $this->serie(Serie::TIPO_NOTA_CREDITO, 'BC01');
        $this->post(self::URL, $this->nota($boleta, $cambios + ['serie_id' => $serie->id]))->assertSessionHasErrors($campo);

        $this->assertSame(0, Comprobante::query()->where('tipo_documento', '07')->count());
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function notasInvalidas(): array
    {
        return [
            'descuento global sobre una boleta' => [[
                'motivo_codigo' => '04',
                'items' => [['descripcion' => 'Descuento', 'unidad_medida' => 'NIU', 'cantidad' => 1, 'precio_unitario' => 1, 'tipo_afectacion_igv' => '10']],
            ], 'motivo_codigo'],
            'ajuste de cuotas sobre una boleta' => [['motivo_codigo' => '13', 'cuotas' => [['monto' => 1, 'fecha' => '2999-01-01']]], 'motivo_codigo'],
            'devolución sin ítems' => [['motivo_codigo' => '07'], 'items'],
        ];
    }

    public function test_the_series_letter_must_match_the_modified_document(): void
    {
        $this->sunatAcepta();
        $factura = $this->facturaEmitida();
        $deBoleta = $this->serie(Serie::TIPO_NOTA_CREDITO, 'BC01');

        $this->post(self::URL, $this->nota($factura, ['serie_id' => $deBoleta->id]))->assertSessionHasErrors('serie_id');
    }

    public function test_documents_of_another_branch_or_not_accepted_cannot_be_referenced(): void
    {
        $this->sunatAcepta();
        $otra = Sucursal::factory()->create(['empresa_id' => $this->sucursal->empresa_id]);
        $ajeno = Comprobante::factory()->create(['sucursal_id' => $otra->id]);
        $pendiente = Comprobante::factory()->pendiente()->create(['sucursal_id' => $this->sucursal->id]);

        $this->getJson("/facturacion/notas/referencia/{$ajeno->id}")->assertForbidden();
        $this->getJson("/facturacion/notas/referencia/{$pendiente->id}")->assertUnprocessable();
        $this->post(self::URL, $this->nota($ajeno))->assertSessionHasErrors('comprobante_id');
    }

    public function test_a_pse_note_states_which_document_it_modifies(): void
    {
        $this->sucursal->empresa->configuracion->update([
            'metodo_emision' => 'pse',
            'facturalo_empresa_id' => 'emp-1',
            'facturalo_token_demo' => 'sk_test_prueba',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            '*/documentos/enviar' => Http::response(['data' => ['estado' => 'ACEPTADA', 'documento' => ['id' => 'doc-1'], 'sunat' => ['codigo' => '0']]]),
            '*/documentos/doc-1.*' => Http::response('<x/>'),
        ]);
        $this->post('/facturacion/pse/comprobantes', $this->factura())->assertSessionHasNoErrors();
        $factura = Comprobante::query()->sole();

        $this->post('/facturacion/pse/notas', $this->nota($factura))->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && ($request['documento']['tipoComprobante'] ?? null) === '07'
            && $request['documento']['nota'] === [
                'documentoQueSeModifica' => 'FACTURA',
                'documentoQueSeModificaSerie' => 'F001',
                'documentoQueSeModificaCorrelativo' => '1',
                'tipoDeNotaDeCredito' => '01',
                'sustento' => 'Anulación de la operación',
            ]);
    }
}
