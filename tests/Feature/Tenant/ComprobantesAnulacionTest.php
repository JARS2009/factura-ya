<?php

namespace Tests\Feature\Tenant;

use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use App\Models\VoidedDocument;
use App\Services\Facturacion\SunatTransporte;
use Greenter\Model\Response\CdrResponse;
use Greenter\Model\Response\StatusResult;
use Greenter\Model\Response\SummaryResult;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Tests\TenantTestCase;

class ComprobantesAnulacionTest extends TenantTestCase
{
    use PreparaFacturacion;

    private function emitirComprobantePse(string $tipo = 'boleta'): Comprobante
    {
        Storage::fake('local');

        $this->prepararEmisor([
            'fe_activo' => true,
            'metodo_emision' => ConfiguracionEmpresa::METODO_PSE,
            'tipo_envio' => ConfiguracionEmpresa::ENVIO_BETA,
            'facturalo_empresa_id' => 'emp-1',
            'facturalo_token_demo' => 'tok-demo',
            'facturalo_webhook_secret_demo' => 'sec-demo',
        ]);

        Http::fake([
            '*/documentos/enviar' => Http::response([
                'data' => [
                    'estado' => 'ACEPTADA',
                    'hash' => 'hash-abc',
                    'documento' => ['id' => 'doc-123'],
                    'sunat' => ['codigo' => '0', 'mensaje' => 'Aceptado'],
                ],
            ]),
            '*/documentos/doc-123.xml' => Http::response('<Invoice><ds:DigestValue>hash-abc</ds:DigestValue></Invoice>'),
            '*/documentos/doc-123.cdr' => Http::response('<ApplicationResponse/>'),
        ]);

        $usuario = $this->usuario();
        $payload = $tipo === 'factura' ? $this->factura() : $this->boleta();

        $this->actuarComo($usuario, $this->sucursal)
            ->post('/facturacion/pse/comprobantes', $payload)
            ->assertRedirect();

        return Comprobante::query()->latest('id')->firstOrFail();
    }

    public function test_lists_comprobantes_with_summary_and_filters(): void
    {
        $comprobante = $this->emitirComprobantePse('factura');
        $usuario = $this->usuario();

        $this->actuarComo($usuario, $this->sucursal)
            ->get('/facturacion/comprobantes')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('facturacion/Comprobantes')
                ->where('resumen.total', 1)
                ->where('resumen.aceptados', 1)
                ->where('resumen.facturas', 1)
                ->where('resumen.boletas', 0)
                ->has('comprobantes.data', 1)
                ->where('comprobantes.data.0.numero', $comprobante->numero)
                ->where('comprobantes.data.0.tiene_xml', true)
                ->where('comprobantes.data.0.tiene_cdr', true));

        $this->actuarComo($usuario, $this->sucursal)
            ->get('/facturacion/comprobantes?tipo=03')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('comprobantes.data', 0));
    }

    public function test_can_void_a_pse_comprobante_and_render_anulado_pdf(): void
    {
        $comprobante = $this->emitirComprobantePse('factura');
        $usuario = $this->usuario();

        Http::fake([
            '*/documentos/anular' => Http::response([
                'data' => [
                    'estado' => 'ANULADA',
                    'documento' => ['id' => 'doc-123'],
                    'sunat' => [
                        'ticket' => 'TCK-PSE-1',
                        'codigo' => '0',
                        'mensaje' => 'Comunicación de baja aceptada',
                    ],
                ],
            ]),
        ]);

        $this->actuarComo($usuario, $this->sucursal)
            ->postJson("/facturacion/comprobantes/{$comprobante->id}/anular", [
                'motivo' => 'Error en el importe',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'status' => 'accepted',
                'ticket' => 'TCK-PSE-1',
            ]);

        $comprobante->refresh();
        $this->assertSame(Comprobante::ESTADO_ANULADO, $comprobante->estado);
        $this->assertSame(VoidedDocument::STATUS_ACCEPTED, VoidedDocument::sole()->status);

        $this->actuarComo($usuario, $this->sucursal)
            ->get("/facturacion/comprobantes/{$comprobante->id}/pdf")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_can_poll_a_processing_pse_void(): void
    {
        $comprobante = $this->emitirComprobantePse('boleta');
        $usuario = $this->usuario();

        Http::fake([
            '*/documentos/anular' => Http::response([
                'data' => [
                    'estado' => 'EN_PROCESO',
                    'documento' => ['id' => 'doc-123'],
                    'sunat' => ['ticket' => 'TCK-PROC-1', 'mensaje' => 'En proceso'],
                ],
            ]),
            '*/documentos/doc-123' => Http::response([
                'data' => [
                    'estado' => 'ANULADA',
                    'documento' => ['id' => 'doc-123'],
                ],
            ]),
        ]);

        $this->actuarComo($usuario, $this->sucursal)
            ->postJson("/facturacion/comprobantes/{$comprobante->id}/anular", [
                'motivo' => 'Operación no realizada',
            ])
            ->assertOk()
            ->assertJson(['success' => true, 'status' => 'processing']);

        $voided = VoidedDocument::sole();
        $this->assertSame(VoidedDocument::STATUS_PROCESSING, $voided->status);
        $this->assertSame(Comprobante::ESTADO_ACEPTADO, $comprobante->fresh()->estado);

        $this->actuarComo($usuario, $this->sucursal)
            ->postJson("/facturacion/bajas/{$voided->id}/consultar")
            ->assertOk()
            ->assertJson(['success' => true, 'status' => 'accepted']);

        $this->assertSame(VoidedDocument::STATUS_ACCEPTED, $voided->fresh()->status);
        $this->assertSame(Comprobante::ESTADO_ANULADO, $comprobante->fresh()->estado);
    }

    public function test_can_void_a_certificate_comprobante_using_greenter(): void
    {
        $certPath = $this->certificadoDePrueba();
        $this->prepararEmisor([
            'fe_activo' => true,
            'metodo_emision' => ConfiguracionEmpresa::METODO_CERTIFICADO,
            'tipo_envio' => ConfiguracionEmpresa::ENVIO_BETA,
            'sol_usuario' => 'MODDATOS',
            'sol_clave' => 'moddatos',
            'certificado_path' => $certPath,
        ]);

        $comprobante = Comprobante::query()->create([
            'empresa_id' => $this->sucursal->empresa_id,
            'sucursal_id' => $this->sucursal->id,
            'serie_id' => $this->serieFactura->id,
            'clave_emision' => (string) Str::uuid(),
            'tipo_documento' => Comprobante::TIPO_FACTURA,
            'serie' => 'F001',
            'correlativo' => 1,
            'fecha_emision' => now(),
            'tipo_operacion' => '0101',
            'moneda' => 'PEN',
            'forma_pago' => Comprobante::FORMA_CONTADO,
            'cliente_tipo_documento' => '6',
            'cliente_numero_documento' => '20601030013',
            'cliente_nombre' => 'CLIENTE SAC',
            'mto_oper_gravadas' => 100,
            'mto_igv' => 18,
            'valor_venta' => 100,
            'total_impuestos' => 18,
            'mto_imp_venta' => 118,
            'datos_emision' => ['detalles' => [], 'cuotas' => [], 'leyendas' => []],
            'metodo_emision' => ConfiguracionEmpresa::METODO_CERTIFICADO,
            'entorno' => ConfiguracionEmpresa::ENVIO_BETA,
            'estado' => Comprobante::ESTADO_ACEPTADO,
            'nombre_archivo' => '20123456789-01-F001-00000001',
        ]);

        $summaryResult = (new SummaryResult)->setSuccess(true)->setTicket('TCK-SUNAT-99');
        $cdr = (new CdrResponse)->setCode('0')->setDescription('La Comunicacion de baja ha sido aceptada');
        $statusResult = (new StatusResult)->setSuccess(true)->setCdrResponse($cdr)->setCdrZip('PK-ZIP-CONTENT');

        $transporte = Mockery::mock(SunatTransporte::class);
        $transporte->shouldReceive('enviarResumen')->once()->andReturn($summaryResult);
        $transporte->shouldReceive('consultarTicket')->once()->andReturn($statusResult);
        $this->app->instance(SunatTransporte::class, $transporte);

        $usuario = $this->usuario();

        $this->actuarComo($usuario, $this->sucursal)
            ->postJson("/facturacion/comprobantes/{$comprobante->id}/anular", [
                'motivo' => 'Error en los datos del cliente',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'status' => 'accepted',
                'ticket' => 'TCK-SUNAT-99',
            ]);

        $voided = VoidedDocument::sole();
        $this->assertSame(VoidedDocument::STATUS_ACCEPTED, $voided->status);
        $this->assertNotNull($voided->xml_path);
        $this->assertNotNull($voided->cdr_path);
        Storage::disk('local')->assertExists($voided->xml_path);
        Storage::disk('local')->assertExists($voided->cdr_path);
        $this->assertSame(Comprobante::ESTADO_ANULADO, $comprobante->fresh()->estado);
    }

    public function test_rejects_voiding_a_non_accepted_comprobante(): void
    {
        $comprobante = $this->emitirComprobantePse('boleta');
        $comprobante->update(['estado' => Comprobante::ESTADO_RECHAZADO]);
        $usuario = $this->usuario();

        $this->actuarComo($usuario, $this->sucursal)
            ->postJson("/facturacion/comprobantes/{$comprobante->id}/anular", [
                'motivo' => 'Error en el importe',
            ])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }
}
