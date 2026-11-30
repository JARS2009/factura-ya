<?php

namespace Tests\Feature\Tenant;

use App\Models\Comprobante;
use App\Models\GuiaRemision;
use App\Models\Serie;
use App\Models\Sucursal;
use App\Services\Facturacion\SunatTransporte;
use DOMDocument;
use DOMXPath;
use Greenter\Model\Response\BillResult;
use Greenter\Model\Response\CdrResponse;
use Greenter\Model\Response\Error;
use Greenter\Model\Response\StatusResult;
use Greenter\Model\Response\SummaryResult;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

class GuiasTest extends TenantTestCase
{
    use PreparaFacturacion;

    private const URL = '/facturacion/certificado/guias';

    private Serie $serieGuia;

    protected function setUp(): void
    {
        parent::setUp();

        config(['inertia.ssr.enabled' => false]);
        Sleep::fake();
        $this->prepararEmisor([
            'sol_usuario' => 'MODDATOS',
            'sol_clave' => 'moddatos',
            'certificado_path' => $this->certificadoDePrueba(),
            'guia_activo' => true,
            'client_id_gre' => 'cliente-prueba',
            'client_secret_gre' => 'secreto-prueba',
        ]);
        $this->serieGuia = $this->serie(Serie::TIPO_GUIA_REMISION, 'T001');
        $this->actuarComo($this->usuario(), $this->sucursal);
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function guia(array $cambios = []): array
    {
        return array_replace([
            'clave_emision' => (string) Str::uuid(),
            'serie_id' => $this->serieGuia->id,
            'motivo_traslado' => '01',
            'modalidad' => '02',
            'fecha_traslado' => now()->toDateString(),
            'peso_total' => 12.5,
            'numero_bultos' => 2,
            'destinatario' => ['tipo_documento' => '6', 'numero_documento' => '20000000001', 'nombre' => 'CLIENTE SAC'],
            'partida' => ['ubigeo' => '220901', 'direccion' => 'JR. LIMA 100'],
            'llegada' => ['ubigeo' => '150101', 'direccion' => 'AV. PERU 1'],
            'vehiculo_placa' => 'abc-123',
            'conductor' => ['tipo_documento' => '1', 'numero_documento' => '45678901', 'nombres' => 'JUAN', 'apellidos' => 'PEREZ', 'licencia' => 'q-45678901'],
            'items' => [['codigo' => 'P001', 'descripcion' => 'Laptop', 'unidad_medida' => 'NIU', 'cantidad' => 3]],
        ], $cambios);
    }

    private function ticket(): SummaryResult
    {
        return (new SummaryResult)->setSuccess(true)->setTicket('ticket-gre');
    }

    private function aceptada(): StatusResult
    {
        return (new StatusResult)->setSuccess(true)->setCode('0')
            ->setCdrResponse((new CdrResponse)->setCode('0')->setDescription('La guía ha sido aceptada')->setReference('https://sunat.example/qr'))
            ->setCdrZip('PK-cdr');
    }

    private function xml(): DOMXPath
    {
        $documento = new DOMDocument;
        $documento->loadXML((string) Storage::disk('local')->get((string) GuiaRemision::query()->sole()->xml_path));

        return new DOMXPath($documento);
    }

    private function valor(DOMXPath $xml, string $consulta): string
    {
        return (string) $xml->evaluate("string({$consulta})");
    }

    public function test_a_private_transport_guide_is_signed_sent_and_accepted(): void
    {
        $transporte = $this->mock(SunatTransporte::class);
        $transporte->shouldReceive('enviarGuia')->once()->andReturn($this->ticket());
        $transporte->shouldReceive('consultarGuia')->once()->andReturn($this->aceptada());

        $this->post(self::URL, $this->guia())->assertSessionHasNoErrors()->assertRedirect('/facturacion/guias');

        $guia = GuiaRemision::query()->sole();
        $this->assertSame(['aceptado', 'T001-00000001', 'ticket-gre', 'https://sunat.example/qr'], [$guia->estado, $guia->numero, $guia->ticket, $guia->contenido_qr]);
        $this->assertSame($this->sucursal->id, $guia->sucursal_id);
        $this->assertSame(0, $this->cupoUsado());
        Storage::disk('local')->assertExists($guia->cdr_path);

        $xml = $this->xml();
        $this->assertSame('DespatchAdvice', $xml->document->documentElement?->localName);
        $this->assertSame('ABC123', $this->valor($xml, "//*[local-name()='TransportEquipment']/*[local-name()='ID']"));
        $this->assertSame('Q45678901', $this->valor($xml, "//*[local-name()='DriverPerson']//*[local-name()='IdentityDocumentReference']/*[local-name()='ID']"));
        $this->assertSame('150101', $this->valor($xml, "//*[local-name()='DeliveryAddress']/*[local-name()='ID']"));
        $this->assertSame('12.500', $this->valor($xml, "//*[local-name()='GrossWeightMeasure']"));
        $this->assertStringStartsWith('%PDF', (string) $this->get("/facturacion/guias/{$guia->id}/pdf")->assertOk()->getContent());
    }

    public function test_public_transport_declares_the_carrier_and_the_delivery_date(): void
    {
        $transporte = $this->mock(SunatTransporte::class);
        $transporte->shouldReceive('enviarGuia')->andReturn($this->ticket());
        $transporte->shouldReceive('consultarGuia')->andReturn($this->aceptada());

        $this->post(self::URL, $this->guia([
            'modalidad' => '01',
            'fecha_entrega' => now()->toDateString(),
            'transportista' => ['numero_documento' => '20415932376', 'nombre' => 'TRANSPORTES SAC'],
        ]))->assertSessionHasNoErrors();

        $xml = $this->xml();
        $this->assertSame('20415932376', $this->valor($xml, "//*[local-name()='CarrierParty']//*[local-name()='ID']"));
        $this->assertSame(now()->toDateString(), $this->valor($xml, "//*[local-name()='LoadingTransportEvent']/*[local-name()='OccurrenceDate']"));
        $this->assertSame('', $this->valor($xml, "//*[local-name()='TransitPeriod']"));
        $this->assertSame('', $this->valor($xml, "//*[local-name()='DriverPerson']"));
    }

    public function test_a_guide_loads_and_cites_the_invoice_it_references(): void
    {
        $transporte = $this->mock(SunatTransporte::class);
        $transporte->shouldReceive('enviar')->andReturn(
            (new BillResult)->setSuccess(true)->setCdrResponse((new CdrResponse)->setCode('0'))->setCdrZip('PK'),
        );
        $transporte->shouldReceive('enviarGuia')->andReturn($this->ticket());
        $transporte->shouldReceive('consultarGuia')->andReturn($this->aceptada());
        $this->post('/facturacion/certificado/comprobantes', $this->factura(['items' => [
            $this->item(),
            $this->item(['descripcion' => 'Instalación', 'unidad_medida' => 'ZZ']),
        ]]));
        $factura = Comprobante::query()->sole();

        $this->getJson("/facturacion/guias/referencia/{$factura->id}")
            ->assertJsonPath('destinatario.numero_documento', '20601030013')
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.descripcion', 'Laptop');
        $this->post(self::URL, $this->guia(['comprobante_id' => $factura->id]))->assertSessionHasNoErrors();

        $this->assertSame('F001-1', $this->valor($this->xml(), "//*[local-name()='AdditionalDocumentReference']/*[local-name()='ID']"));
    }

    public function test_while_sunat_processes_it_the_retry_only_asks_for_the_ticket(): void
    {
        $enProceso = (new StatusResult)->setCode('98')->setError(new Error('98', 'En proceso'));
        $transporte = $this->mock(SunatTransporte::class);
        $transporte->shouldReceive('enviarGuia')->once()->andReturn($this->ticket());
        // Tres consultas tras el envío y una cuarta al reintentar.
        $transporte->shouldReceive('consultarGuia')->times(4)->andReturn($enProceso, $enProceso, $enProceso, $this->aceptada());

        $this->post(self::URL, $this->guia())->assertSessionHasNoErrors();
        $guia = GuiaRemision::query()->sole();
        $this->assertSame('pendiente', $guia->estado);

        $this->post(self::URL."/{$guia->id}/reintentar")->assertSessionHasNoErrors();

        $this->assertSame('aceptado', $guia->fresh()->estado);
        $this->assertSame(2, $this->serieGuia->fresh()->numero_actual);
    }

    /** @param array<string, mixed> $cambios */
    #[DataProvider('guiasInvalidas')]
    public function test_incomplete_transport_data_stops_the_guide(array $cambios, string $campo): void
    {
        $this->mock(SunatTransporte::class)->shouldNotReceive('enviarGuia');

        $this->post(self::URL, $this->guia($cambios))->assertSessionHasErrors($campo);

        $this->assertDatabaseCount('guias_remision', 0);
        $this->assertSame(1, $this->serieGuia->fresh()->numero_actual);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function guiasInvalidas(): array
    {
        return [
            'privado sin placa' => [['vehiculo_placa' => ''], 'vehiculo_placa'],
            'público sin transportista' => [['modalidad' => '01'], 'transportista'],
            'compra sin proveedor' => [['motivo_traslado' => '02'], 'tercero'],
            'entre locales sin código' => [['motivo_traslado' => '04'], 'partida.cod_local'],
            'ubigeo incompleto' => [['llegada' => ['ubigeo' => '1501', 'direccion' => 'X']], 'llegada.ubigeo'],
            'un servicio como bien' => [['items' => [['descripcion' => 'Instalación', 'unidad_medida' => 'ZZ', 'cantidad' => 1]]], 'items.0.unidad_medida'],
            'traslado en el pasado' => [['fecha_traslado' => '2000-01-01'], 'fecha_traslado'],
        ];
    }

    public function test_the_list_only_shows_guides_of_the_active_branch(): void
    {
        $propia = GuiaRemision::factory()->create(['sucursal_id' => $this->sucursal->id]);
        GuiaRemision::factory()->create(['sucursal_id' => Sucursal::factory()->create(['empresa_id' => $this->sucursal->empresa_id])->id]);

        $this->get('/facturacion/guias/emitidas')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('facturacion/GuiasEmitidas')
            ->has('guias.data', 1)
            ->where('guias.data.0.id', $propia->id));
    }

    public function test_guides_must_be_enabled_for_the_company(): void
    {
        $this->mock(SunatTransporte::class)->shouldNotReceive('enviarGuia');
        $this->sucursal->empresa->configuracion->update(['guia_activo' => false]);

        $this->post(self::URL, $this->guia())->assertSessionHasErrors('emision');
    }

    public function test_guides_and_documents_of_another_branch_are_forbidden(): void
    {
        $otra = Sucursal::factory()->create(['empresa_id' => $this->sucursal->empresa_id]);
        $guia = GuiaRemision::factory()->create(['sucursal_id' => $otra->id]);
        $comprobante = Comprobante::factory()->create(['sucursal_id' => $otra->id]);

        $this->get("/facturacion/guias/{$guia->id}/pdf")->assertForbidden();
        $this->get("/facturacion/guias/{$guia->id}/xml")->assertForbidden();
        $this->post(self::URL."/{$guia->id}/reintentar")->assertForbidden();
        $this->getJson("/facturacion/guias/referencia/{$comprobante->id}")->assertForbidden();
    }

    public function test_the_pse_receives_the_guide_and_its_webhook_settles_it(): void
    {
        $this->sucursal->empresa->configuracion->update([
            'metodo_emision' => 'pse',
            'facturalo_empresa_id' => 'emp-1',
            'facturalo_token_demo' => 'sk_test_prueba',
            'facturalo_webhook_secret_demo' => 'secreto-webhook',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            '*/guias/enviar' => Http::response(['data' => ['estado' => 'EN_PROCESO', 'guia' => ['id' => 'guia-1'], 'sunat' => ['ticket' => 'T-9']]]),
            '*/guias/guia-1.*' => Http::response('<x/>'),
        ]);

        $this->post('/facturacion/pse/guias', $this->guia())->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/guias/enviar')
            && $request->header('Authorization') === ['sk_test_prueba']
            && $request['guia']['tipoTransporte'] === '02'
            && $request['guia']['datosTransportista'] === ['numeroPlaca' => 'ABC123']
            && $request['guia']['datosChofer']['numeroLicencia'] === 'Q45678901'
            && $request['guia']['puntoLlegada'] === ['ubigeo' => '150101', 'direccion' => 'AV. PERU 1']
            && $request['guia']['datosTraslado']['pesoBrutoTotal'] == 12.5);
        $guia = GuiaRemision::query()->sole();
        $this->assertSame(['pendiente', 'guia-1'], [$guia->estado, $guia->facturalo_documento_id]);

        $evento = (string) json_encode([
            'evento' => 'guia.sunat.respuesta',
            'entorno' => 'demo',
            'guia' => ['id' => 'guia-1'],
            'sunat' => ['estado' => 'ACEPTADA', 'codigo' => '0', 'mensaje' => 'Aceptada'],
            'cadenaQr' => 'cadena-qr',
        ]);
        $this->call('POST', "/webhooks/facturalo/{$this->sucursal->empresa_id}/demo", server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_FACTURALO_FIRMA' => hash_hmac('sha256', $evento, 'secreto-webhook'),
        ], content: $evento)->assertOk();

        $this->assertSame(['aceptado', 'cadena-qr'], [$guia->fresh()->estado, $guia->fresh()->contenido_qr]);
    }
}
