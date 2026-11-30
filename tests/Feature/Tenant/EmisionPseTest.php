<?php

namespace Tests\Feature\Tenant;

use App\Models\Comprobante;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TenantTestCase;

class EmisionPseTest extends TenantTestCase
{
    use PreparaFacturacion;

    private const URL = '/facturacion/pse/comprobantes';

    private const API = 'https://api.facturalo.pe/api/v3';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.facturalo.base_url' => self::API, 'inertia.ssr.enabled' => false]);
        Http::preventStrayRequests();
        Storage::fake('local');

        $this->prepararEmisor([
            'metodo_emision' => 'pse',
            'facturalo_empresa_id' => 'emp-1',
            'facturalo_token_demo' => 'sk_test_prueba',
            'facturalo_webhook_secret_demo' => 'secreto-webhook',
        ]);
        $this->actuarComo($this->usuario(), $this->sucursal);
    }

    /** @return array<string, mixed> */
    private function respuesta(string $estado, string $codigo = '0', float $total = 118): array
    {
        return [
            'success' => true,
            'data' => [
                'estado' => $estado,
                'documento' => ['id' => 'doc-1', 'serie' => 'B001', 'correlativo' => '00000001', 'tipo' => 'BOLETA'],
                'sunat' => ['codigo' => $codigo, 'mensaje' => "Respuesta {$estado}", 'notas' => []],
                'hash' => 'hash-pse',
                'cadenaQr' => "20123456789 | 03 | B001 | 00000001 | 18.00 | {$total} | 29/11/2026 | 1 | 00000000 | hash-pse |",
            ],
        ];
    }

    private function descargas(): void
    {
        Http::fake([
            self::API.'/documentos/doc-1.xml' => Http::response('<Invoice/>'),
            self::API.'/documentos/doc-1.cdr' => Http::response('<ApplicationResponse/>'),
        ]);
    }

    public function test_an_accepted_receipt_is_sent_with_the_company_token_and_its_files_are_kept(): void
    {
        $this->descargas();
        Http::fake([self::API.'/documentos/enviar' => Http::response($this->respuesta('ACEPTADA'))]);

        $this->post(self::URL, $this->boleta())->assertSessionHasNoErrors();

        $comprobante = Comprobante::query()->sole();
        $this->assertSame(['aceptado', 'pse', 'doc-1', 'hash-pse'], [$comprobante->estado, $comprobante->metodo_emision, $comprobante->facturalo_documento_id, $comprobante->hash]);
        $this->assertNull($comprobante->sunat_notas);
        $this->assertSame('<Invoice/>', Storage::disk('local')->get($comprobante->xml_path));
        $this->assertStringStartsWith('PK', (string) Storage::disk('local')->get($comprobante->cdr_path));
        Http::assertSent(fn (Request $request) => $request->url() === self::API.'/documentos/enviar'
            && $request->header('Authorization') === ['sk_test_prueba']
            && $request->header('Idempotency-Key') === [$comprobante->clave_emision]
            && $request['webhook'] === false
            && $request['documento']['serie'] === 'B001'
            && $request['documento']['correlativo'] === '1'
            && $request['documento']['formaPago'] === 'CONTADO'
            && $request['documento']['porcentajeIgv'] == 18);
    }

    public function test_the_variations_are_translated_to_the_api_fields(): void
    {
        $this->descargas();
        Http::fake([self::API.'/documentos/enviar' => Http::response($this->respuesta('ACEPTADA'))]);
        $vence = now()->addDays(15)->toDateString();

        $this->post(self::URL, $this->factura([
            'forma_pago' => 'credito',
            'descuento_global' => 11.8,
            'items' => [
                $this->item(['precio_unitario' => 1180, 'descuento' => 11.8]),
                $this->item(['descripcion' => 'Bolsa', 'cantidad' => 2, 'precio_unitario' => 0.59, 'impuesto_bolsa' => true]),
                $this->item(['descripcion' => 'Muestra', 'precio_unitario' => 10, 'gratuito' => true]),
            ],
            'detraccion' => ['codigo' => '037', 'medio_pago' => '001', 'cuenta' => '00-123', 'porcentaje' => 10],
            // 1180 - 11.80 + 2.18 - 11.80 = 1158.58; detracción 115.86.
            'cuotas' => [['monto' => 1042.72, 'fecha' => $vence]],
        ]))->assertSessionHasNoErrors();

        Http::assertSent(function (Request $request) use ($vence): bool {
            if ($request->url() !== self::API.'/documentos/enviar') {
                return false;
            }

            $documento = $request['documento'];

            return $documento['sunatTransaccion'] === '1001'
                && $documento['detraccion'] == ['tipo' => '037', 'medioPago' => '001', 'ctaBanco' => '00-123', 'porcentaje' => 10, 'monto' => 115.86]
                && $documento['cuotas'] == [['numero' => 'Cuota001', 'monto' => 1042.72, 'fechaPago' => $vence]]
                && $documento['descuentoGlobal'] == 11.8
                && $documento['items'][0]['descuento'] == 11.8
                && $documento['items'][1]['impuestoBolsa'] === true
                && $documento['items'][2]['tipoIgv'] === '11'
                && $documento['cliente']['tipoDocumento'] === '6';
        });
    }

    public function test_a_different_total_calculated_by_the_pse_is_reported(): void
    {
        $this->descargas();
        Http::fake([self::API.'/documentos/enviar' => Http::response($this->respuesta('ACEPTADA', total: 117.99))]);

        $this->post(self::URL, $this->boleta());

        $this->assertStringContainsString('117.99', Comprobante::query()->sole()->sunat_notas[0]);
    }

    public function test_a_timeout_stays_pending_and_the_retry_resends_the_same_request(): void
    {
        $this->descargas();
        $intentos = 0;
        Http::fake([self::API.'/documentos/enviar' => function () use (&$intentos) {
            return ++$intentos === 1
                ? throw new ConnectionException('timeout')
                : Http::response($this->respuesta('ACEPTADA'));
        }]);

        $this->post(self::URL, $this->boleta())->assertSessionHasNoErrors();
        $comprobante = Comprobante::query()->sole();
        $this->assertSame('pendiente', $comprobante->estado);

        $this->post(self::URL."/{$comprobante->id}/reintentar")->assertSessionHasNoErrors();

        $this->assertSame('aceptado', $comprobante->fresh()->estado);
        $this->assertSame(2, $intentos);
        $this->assertSame(1, $this->cupoUsado());
    }

    public function test_a_document_the_pse_already_has_is_consulted_instead_of_resent(): void
    {
        $this->descargas();
        Http::fake([
            self::API.'/documentos/enviar' => Http::response($this->respuesta('EN_PROCESO')),
            self::API.'/documentos/doc-1' => Http::response($this->respuesta('ACEPTADA')),
        ]);

        $this->post(self::URL, $this->boleta());
        $comprobante = Comprobante::query()->sole();
        $this->assertSame(['pendiente', 'doc-1'], [$comprobante->estado, $comprobante->facturalo_documento_id]);

        $this->post(self::URL."/{$comprobante->id}/reintentar");

        $this->assertSame('aceptado', $comprobante->fresh()->estado);
        Http::assertSent(fn (Request $request) => $request->method() === 'GET' && $request->url() === self::API.'/documentos/doc-1');
    }

    public function test_an_invalid_request_is_rejected_and_the_quota_returned(): void
    {
        Http::fake([self::API.'/documentos/enviar' => Http::response(['message' => 'Los datos enviados no son válidos.'], 422)]);

        $this->post(self::URL, $this->boleta());

        $this->assertSame(['rechazado', 'PSE-422'], [Comprobante::query()->sole()->estado, Comprobante::query()->sole()->sunat_codigo]);
        $this->assertSame(0, $this->cupoUsado());
    }

    public function test_a_plan_problem_can_be_retried(): void
    {
        Http::fake([self::API.'/documentos/enviar' => Http::response(['message' => 'Sin plan'], 403)]);

        $this->post(self::URL, $this->boleta());

        $this->assertSame('pendiente', Comprobante::query()->sole()->estado);
        $this->assertSame(1, $this->cupoUsado());
    }

    public function test_production_without_an_active_alta_creates_nothing(): void
    {
        $this->sucursal->empresa->configuracion->update(['tipo_envio' => 'produccion', 'facturalo_token_produccion' => 'sk_live_prueba']);

        $this->post(self::URL, $this->boleta())->assertSessionHasErrors('emision');

        $this->assertDatabaseCount('comprobantes', 0);
        Http::assertNothingSent();
    }

    /** @param array<string, mixed> $evento */
    private function webhook(array $evento, string $secreto): TestResponse
    {
        $cuerpo = (string) json_encode($evento);

        return $this->call(
            'POST',
            "/webhooks/facturalo/{$this->sucursal->empresa_id}/demo",
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_FACTURALO_FIRMA' => hash_hmac('sha256', $cuerpo, $secreto),
            ],
            content: $cuerpo,
        );
    }

    /** @return array<string, mixed> */
    private function eventoAceptado(): array
    {
        return ['id' => 'evt-1', 'evento' => 'documento.sunat.respuesta', 'entorno' => 'demo'] + $this->respuesta('ACEPTADA')['data'];
    }

    public function test_a_signed_webhook_settles_a_pending_document(): void
    {
        $this->descargas();
        // Tras un timeout todavía no se conoce el id de Facturalo.
        $comprobante = Comprobante::factory()->pendiente()->create([
            'sucursal_id' => $this->sucursal->id,
            'metodo_emision' => 'pse',
            'correlativo' => 1,
        ]);
        auth()->logout();

        $this->webhook($this->eventoAceptado(), 'secreto-webhook')->assertOk();

        $this->assertSame(['aceptado', 'doc-1'], [$comprobante->fresh()->estado, $comprobante->fresh()->facturalo_documento_id]);
    }

    public function test_a_webhook_with_a_wrong_signature_returns_401_and_changes_nothing(): void
    {
        $comprobante = Comprobante::factory()->pendiente()->create(['sucursal_id' => $this->sucursal->id, 'metodo_emision' => 'pse', 'correlativo' => 1]);

        $this->webhook($this->eventoAceptado(), 'otro-secreto')->assertUnauthorized();

        $this->assertSame('pendiente', $comprobante->fresh()->estado);
    }

    public function test_a_webhook_for_an_unknown_document_returns_404_so_it_is_retried(): void
    {
        $this->webhook($this->eventoAceptado(), 'secreto-webhook')->assertNotFound();
    }
}
