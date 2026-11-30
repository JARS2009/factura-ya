<?php

namespace Tests\Feature\Tenant;

use App\Models\Comprobante;
use App\Models\Sucursal;
use App\Models\VoidedDocument;
use App\Services\Facturacion\SunatTransporte;
use Greenter\Model\Response\CdrResponse;
use Greenter\Model\Response\Error;
use Greenter\Model\Response\StatusResult;
use Greenter\Model\Response\SummaryResult;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TenantTestCase;

/** Bajas con certificado propio: qué se envía y cuándo se da por anulado. */
class BajasTest extends TenantTestCase
{
    use PreparaFacturacion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararEmisor([
            'sol_usuario' => 'MODDATOS',
            'sol_clave' => 'moddatos',
            'certificado_path' => $this->certificadoDePrueba(),
        ]);
        $this->actuarComo($this->usuario(), $this->sucursal);
    }

    private function aceptada(): Comprobante
    {
        return Comprobante::factory()->create(['sucursal_id' => $this->sucursal->id]);
    }

    private function sunat(): MockInterface
    {
        $transporte = $this->mock(SunatTransporte::class);
        $transporte->shouldReceive('enviarResumen')->andReturn((new SummaryResult)->setSuccess(true)->setTicket('T-1'));

        return $transporte;
    }

    private function anular(Comprobante $comprobante): TestResponse
    {
        return $this->postJson("/facturacion/comprobantes/{$comprobante->id}/anular", ['motivo' => 'Error en el importe']);
    }

    private function cdr(string $codigo): StatusResult
    {
        return (new StatusResult)->setSuccess(true)->setCode($codigo === '0' ? '0' : '99')
            ->setCdrResponse((new CdrResponse)->setCode($codigo)->setDescription('Respuesta'))->setCdrZip('PK');
    }

    public function test_a_receipt_is_voided_with_a_daily_summary_not_with_a_voiding_communication(): void
    {
        $this->sunat()->shouldReceive('consultarTicket')->andReturn($this->cdr('0'));
        $boleta = $this->aceptada();

        $this->anular($boleta)->assertOk()->assertJson(['status' => 'accepted']);

        $baja = VoidedDocument::query()->sole();
        $this->assertStringStartsWith('RC-', $baja->identifier);
        $xml = (string) Storage::disk('local')->get((string) $baja->xml_path);
        $this->assertStringContainsString('SummaryDocuments', $xml);
        $this->assertStringContainsString('<cbc:ConditionCode>3</cbc:ConditionCode>', $xml);
        $this->assertSame('anulado', $boleta->fresh()->estado);
    }

    public function test_a_voiding_rejected_by_sunat_leaves_the_document_accepted(): void
    {
        $this->sunat()->shouldReceive('consultarTicket')->andReturn($this->cdr('2375'));
        $boleta = $this->aceptada();

        $this->anular($boleta)->assertUnprocessable();

        $this->assertSame('error', VoidedDocument::query()->sole()->status);
        $this->assertSame('aceptado', $boleta->fresh()->estado);
    }

    public function test_a_connection_failure_while_polling_keeps_the_voiding_in_process(): void
    {
        $this->sunat()->shouldReceive('consultarTicket')->andReturn(
            (new StatusResult)->setError(new Error('HTTP', 'Error Fetching http headers')),
            $this->cdr('0'),
        );
        $boleta = $this->aceptada();

        $this->anular($boleta)->assertOk()->assertJson(['status' => 'processing']);
        $baja = VoidedDocument::query()->sole();
        $this->assertSame('processing', $baja->status);

        $this->postJson("/facturacion/bajas/{$baja->id}/consultar")->assertOk()->assertJson(['status' => 'accepted']);

        $this->assertSame('anulado', $boleta->fresh()->estado);
    }

    public function test_a_failure_before_sending_does_not_leave_the_document_blocked(): void
    {
        $transporte = $this->mock(SunatTransporte::class);
        $transporte->shouldReceive('enviarResumen')->andThrow(new RuntimeException('sin red'));
        $boleta = $this->aceptada();

        $this->anular($boleta)->assertUnprocessable();
        $this->anular($boleta)->assertUnprocessable();

        // El segundo intento llega a enviarse: la primera baja quedó como error, no «en proceso».
        $this->assertSame(['RC-'.now()->format('Ymd').'-001', 'RC-'.now()->format('Ymd').'-002'], VoidedDocument::query()->orderBy('id')->pluck('identifier')->all());
    }

    public function test_the_status_of_another_branch_voiding_cannot_be_queried(): void
    {
        $this->sunat()->shouldReceive('consultarTicket')->once()->andReturn(
            (new StatusResult)->setError(new Error('HTTP', 'Error Fetching http headers')),
        );
        $this->anular($this->aceptada())->assertOk();
        $baja = VoidedDocument::query()->sole();
        $otraSucursal = Sucursal::factory()->create(['empresa_id' => $this->sucursal->empresa_id]);

        $this->actuarComo($this->usuario(), $otraSucursal)
            ->postJson("/facturacion/bajas/{$baja->id}/consultar")
            ->assertForbidden();
    }

    public function test_after_seven_days_a_credit_note_is_required(): void
    {
        $this->mock(SunatTransporte::class)->shouldNotReceive('enviarResumen');
        $boleta = $this->aceptada();
        $boleta->update(['fecha_emision' => now()->subDays(8)]);

        $this->anular($boleta)->assertUnprocessable()->assertJsonFragment(['error' => 'Pasaron más de 7 días desde la emisión: corresponde una nota de crédito.']);
    }

    public function test_a_document_with_a_live_note_cannot_be_voided_first(): void
    {
        $this->mock(SunatTransporte::class)->shouldNotReceive('enviarResumen');
        $boleta = $this->aceptada();
        Comprobante::factory()->create(['sucursal_id' => $this->sucursal->id, 'tipo_documento' => '07', 'serie' => 'BC01', 'comprobante_afectado_id' => $boleta->id]);

        $this->anular($boleta)->assertUnprocessable();

        $this->assertDatabaseCount('voided_documents', 0);
    }
}
