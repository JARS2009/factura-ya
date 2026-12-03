<?php

namespace Tests\Feature\Tenant;

use App\Jobs\ProcesarMensajeWhatsApp;
use App\Models\Comprobante;
use App\Models\GuiaRemision;
use App\Models\IaApiKey;
use App\Models\Role;
use App\Models\Serie;
use App\Models\User;
use App\Models\WhatsappLink;
use App\Models\WhatsappSolicitud;
use App\Services\Facturacion\SunatTransporte;
use App\Services\WhatsApp\WhatsAppClient;
use Greenter\Model\Response\BillResult;
use Greenter\Model\Response\CdrResponse;
use Greenter\Model\Response\StatusResult;
use Greenter\Model\Response\SummaryResult;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TenantTestCase;

class WhatsAppTest extends TenantTestCase
{
    use PreparaFacturacion;

    private const TELEFONO = '51987654321';

    private const WHATSAPP = 'http://whatsapp:3000/v1/messages';

    private const GEMINI = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'inertia.ssr.enabled' => false,
            'services.whatsapp.url' => 'http://whatsapp:3000',
            'services.whatsapp.token' => 'wa_clave',
            'services.apiperu.token' => 'apiperu',
        ]);
        Http::preventStrayRequests();
        Sleep::fake();

        $this->prepararEmisor([
            'sol_usuario' => 'MODDATOS',
            'sol_clave' => 'moddatos',
            'certificado_path' => $this->certificadoDePrueba(),
            'guia_activo' => true,
            'client_id_gre' => 'cliente-prueba',
            'client_secret_gre' => 'secreto-prueba',
        ]);
        $this->user = $this->usuario(Role::SUPER_ADMIN, ['name' => 'ROJAS SOLIS, JOHAN', 'telefono' => self::TELEFONO]);
    }

    private function conectado(): void
    {
        WhatsappLink::query()->create([
            'telefono' => self::TELEFONO,
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->user->id,
            'conectado_at' => now(),
        ]);
        $this->user->forceFill(['whatsapp_conectado_at' => now()])->save();
    }

    private function llega(string $texto, string $telefono = self::TELEFONO): void
    {
        (new ProcesarMensajeWhatsApp(['id' => uniqid(), 'phone' => $telefono, 'type' => 'text', 'text' => $texto, 'audio' => null]))
            ->handle(app(WhatsAppClient::class));
    }

    /**
     * Lo que «entiende» Gemini en cada llamada, en orden.
     *
     * @param  array<string, mixed>  ...$respuestas
     */
    private function geminiEntiende(array ...$respuestas): void
    {
        if (IaApiKey::query()->doesntExist()) {
            IaApiKey::query()->create(['nombre' => 'Cuenta 1', 'proveedor' => 'gemini', 'modelo' => 'gemini-2.5-flash', 'api_key' => 'AIza-prueba', 'prioridad' => 1]);
        }

        $secuencia = Http::sequence();

        foreach ($respuestas as $respuesta) {
            $secuencia->push([
                'candidates' => [['content' => ['parts' => [['text' => json_encode($respuesta + [
                    'tipo_documento' => 'ninguno',
                    'cliente_documento' => '',
                    'documento_referencia' => '',
                    'motivo_codigo' => '',
                    'motivo_descripcion' => '',
                    'items' => [],
                    'observaciones' => '',
                    'respuesta' => '',
                    'transcripcion' => '',
                ])]]]]],
                'usageMetadata' => ['totalTokenCount' => 120],
            ]);
        }

        Http::fake([self::GEMINI => $secuencia]);
    }

    /** @return array<string, mixed> */
    private function pedidoDeFactura(): array
    {
        return [
            'accion' => 'emitir',
            'tipo_documento' => 'factura',
            'cliente_documento' => '20601030013',
            'items' => [['descripcion' => 'MEMORIA USB 64GB', 'cantidad' => 2, 'precio_unitario' => 35, 'es_servicio' => false, 'unidad_medida' => 'NIU']],
        ];
    }

    /** @param array<string, mixed> ...$siguientes Lo que entiende de los mensajes que vienen después. */
    private function facturaPedida(array ...$siguientes): void
    {
        $this->geminiEntiende($this->pedidoDeFactura(), ...$siguientes);
        Http::fake(['https://apiperu.dev/api/ruc' => Http::response([
            'success' => true,
            'data' => ['nombre_o_razon_social' => 'CLIENTE SAC', 'direccion_completa' => 'AV. PERU 1'],
        ])]);
    }

    /** @return list<array<string, mixed>> */
    private function enviados(): array
    {
        return Http::recorded(fn (Request $r): bool => $r->url() === self::WHATSAPP)
            ->map(fn (array $par): array => $par[0]->data())
            ->values()
            ->all();
    }

    public function test_the_super_admin_sends_the_connection_request_to_the_users_phone(): void
    {
        Http::fake([self::WHATSAPP => Http::response(['id' => 'x'], 201)]);

        $this->actuarComo($this->usuario(), $this->sucursal)
            ->post("/users/{$this->user->id}/whatsapp")
            ->assertSessionHas('success');

        $vinculo = WhatsappLink::query()->where('telefono', self::TELEFONO)->sole();
        $this->assertSame([$this->tenant->id, $this->user->id, null], [$vinculo->tenant_id, $vinculo->user_id, $vinculo->conectado_at]);
        $this->assertSame(self::TELEFONO, $this->enviados()[0]['to']);
        $this->assertStringContainsString('Responde *SI*', $this->enviados()[0]['text']);
    }

    public function test_a_user_without_a_phone_cannot_be_connected(): void
    {
        $sinTelefono = $this->usuario(Role::OPERADOR);

        $this->actuarComo($this->usuario(), $this->sucursal)
            ->post("/users/{$sinTelefono->id}/whatsapp")
            ->assertSessionHas('error', 'Registra primero un número de celular válido para el usuario.');

        $this->assertSame(0, WhatsappLink::query()->count());
    }

    public function test_only_the_super_admin_connects_phones(): void
    {
        $this->actuarComo($this->usuario(Role::ADMINISTRADOR), $this->sucursal)
            ->post("/users/{$this->user->id}/whatsapp")
            ->assertForbidden();
    }

    public function test_the_phone_is_saved_with_the_country_code(): void
    {
        $this->actuarComo($this->usuario(), $this->sucursal)
            ->put("/users/{$this->user->id}", [
                'role_id' => $this->user->role_id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'telefono' => '912 345 678',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('51912345678', $this->user->refresh()->telefono);
    }

    public function test_answering_si_finishes_the_connection(): void
    {
        Http::fake([self::WHATSAPP => Http::response(['id' => 'x'], 201)]);
        WhatsappLink::query()->create(['telefono' => self::TELEFONO, 'tenant_id' => $this->tenant->id, 'user_id' => $this->user->id]);

        $this->llega('Si');

        $this->assertNotNull(WhatsappLink::query()->sole()->conectado_at);
        $this->assertNotNull($this->user->refresh()->whatsapp_conectado_at);
        $this->assertStringContainsString('Johan', $this->enviados()[0]['text']);
    }

    public function test_an_unknown_number_gets_no_answer(): void
    {
        Http::fake([self::WHATSAPP => Http::response(['id' => 'x'], 201)]);

        $this->llega('Emite una factura', '51900000000');

        Http::assertNothingSent();
    }

    public function test_a_request_shows_the_details_and_waits_for_confirmation(): void
    {
        Http::fake([self::WHATSAPP => Http::response(['id' => 'x'], 201)]);
        $this->conectado();
        $this->facturaPedida();

        $this->llega('Emite una factura al RUC 20601030013 por 2 memorias USB a 35 soles');

        $solicitud = WhatsappSolicitud::query()->sole();
        $this->assertSame([WhatsappSolicitud::ESTADO_PENDIENTE, $this->sucursal->id, $this->serieFactura->id], [$solicitud->estado, $solicitud->sucursal_id, $solicitud->datos['serie_id']]);
        $this->assertDatabaseEmpty('comprobantes');

        $resumen = $this->enviados()[0]['text'];
        $this->assertStringContainsString('CLIENTE SAC', $resumen);
        $this->assertStringContainsString('*TOTAL: S/ 70.00*', $resumen);
        $this->assertStringContainsString('IGV (18%): S/ 10.68', $resumen);
    }

    public function test_confirming_issues_the_invoice_and_sends_the_pdf_and_xml(): void
    {
        Http::fake([self::WHATSAPP => Http::response(['id' => 'x'], 201)]);
        $this->mock(SunatTransporte::class)->shouldReceive('enviar')->once()->andReturn(
            (new BillResult)->setSuccess(true)->setCdrResponse((new CdrResponse)->setCode('0')->setDescription('Aceptada'))->setCdrZip('PK-cdr'),
        );
        $this->conectado();
        $this->facturaPedida();
        $this->llega('Factura al RUC 20601030013 por 2 USB a 35');

        $this->llega('SI');
        $this->llega('SI');

        $comprobante = Comprobante::query()->sole();
        $this->assertSame([Comprobante::ESTADO_ACEPTADO, '70.00', 'CLIENTE SAC', $this->user->id], [$comprobante->estado, $comprobante->mto_imp_venta, $comprobante->cliente_nombre, $comprobante->user_id]);
        $this->assertSame($comprobante->id, WhatsappSolicitud::query()->sole()->comprobante_id);

        $enviados = $this->enviados();
        $this->assertStringContainsString('aceptada por SUNAT', $enviados[2]['text']);
        $this->assertSame('20123456789-01-F001-1.pdf', $enviados[3]['pdf']['filename']);
        $this->assertSame(['20123456789-01-F001-1.xml', 'application/xml'], [$enviados[4]['document']['filename'], $enviados[4]['document']['mimetype']]);
        $this->assertStringContainsString('No tengo ningún documento', $enviados[5]['text']);
    }

    public function test_answering_no_cancels_without_issuing(): void
    {
        Http::fake([self::WHATSAPP => Http::response(['id' => 'x'], 201)]);
        $this->conectado();
        $this->facturaPedida();
        $this->llega('Factura al RUC 20601030013 por 2 USB a 35');

        $this->llega('No');

        $this->assertSame(WhatsappSolicitud::ESTADO_CANCELADA, WhatsappSolicitud::query()->sole()->estado);
        $this->assertDatabaseEmpty('comprobantes');
    }

    public function test_an_expired_request_cannot_be_confirmed(): void
    {
        Http::fake([self::WHATSAPP => Http::response(['id' => 'x'], 201)]);
        $this->conectado();
        $this->facturaPedida();
        $this->llega('Factura al RUC 20601030013 por 2 USB a 35');

        $this->travel(WhatsappSolicitud::MINUTOS_VIGENCIA + 1)->minutes();
        $this->llega('SI');

        $this->assertDatabaseEmpty('comprobantes');
        $this->assertStringContainsString('No tengo ningún documento', $this->enviados()[1]['text']);
    }

    public function test_an_invoice_without_a_ruc_asks_for_it(): void
    {
        Http::fake([self::WHATSAPP => Http::response(['id' => 'x'], 201)]);
        $this->conectado();
        $this->geminiEntiende([
            'accion' => 'emitir',
            'tipo_documento' => 'factura',
            'cliente_documento' => '1076',
            'items' => [['descripcion' => 'USB', 'cantidad' => 1, 'precio_unitario' => 35, 'es_servicio' => false, 'unidad_medida' => 'NIU']],
        ]);

        $this->llega('Emite una factura al RUC 10 76 por un USB de 35 soles');

        $this->assertDatabaseEmpty('whatsapp_solicitudes');
        $this->assertStringContainsString('El RUC debe tener 11 dígitos', $this->enviados()[0]['text']);
    }

    private function sunatAcepta(int $veces): void
    {
        $this->mock(SunatTransporte::class)->shouldReceive('enviar')->times($veces)->andReturn(
            (new BillResult)->setSuccess(true)->setCdrResponse((new CdrResponse)->setCode('0')->setDescription('Aceptada'))->setCdrZip('PK-cdr'),
        );
    }

    /** Texto que recibió Gemini en su llamada número $n (desde 1). */
    private function loQueVioGemini(int $n): string
    {
        $llamadas = Http::recorded(fn (Request $r): bool => $r->url() === self::GEMINI)->values();

        return (string) $llamadas[$n - 1][0]->data()['contents'][0]['parts'][0]['text'];
    }

    public function test_a_credit_note_for_that_invoice_uses_the_conversation(): void
    {
        Http::fake([self::WHATSAPP => Http::response(['id' => 'x'], 201)]);
        $this->sunatAcepta(2);
        $this->serie(Serie::TIPO_NOTA_CREDITO, 'FC01');
        $this->conectado();
        $this->facturaPedida([
            'accion' => 'emitir',
            'tipo_documento' => 'nota_credito',
            'documento_referencia' => 'F001-1',
            'motivo_codigo' => '01',
        ]);
        $this->llega('Factura al RUC 20601030013 por 2 USB a 35');
        $this->llega('SI');

        $this->llega('Emite una nota de crédito de esa factura');

        // La IA recibe la conversación y los últimos documentos para saber cuál es «esa factura».
        $contexto = $this->loQueVioGemini(2);
        $this->assertStringContainsString('Usuario: Factura al RUC 20601030013 por 2 USB a 35', $contexto);
        $this->assertStringContainsString('FACTURA F001-1 · cliente 20601030013 CLIENTE SAC', $contexto);
        $enviados = $this->enviados();
        $this->assertStringContainsString('Modifica: *FACTURA F001-00000001*', $enviados[array_key_last($enviados)]['text']);

        $this->llega('SI');

        $factura = Comprobante::query()->where('tipo_documento', Comprobante::TIPO_FACTURA)->sole();
        $nota = Comprobante::query()->where('tipo_documento', Comprobante::TIPO_NOTA_CREDITO)->sole();
        $this->assertSame([Comprobante::ESTADO_ACEPTADO, 'FC01', $factura->id, '70.00', '01'], [$nota->estado, $nota->serie, $nota->comprobante_afectado_id, $nota->mto_imp_venta, $nota->motivo_codigo]);
    }

    public function test_a_credit_note_needs_to_know_which_invoice(): void
    {
        Http::fake([self::WHATSAPP => Http::response(['id' => 'x'], 201)]);
        $this->conectado();
        $this->geminiEntiende(['accion' => 'emitir', 'tipo_documento' => 'nota_credito']);

        $this->llega('Emite una nota de crédito');

        $this->assertDatabaseEmpty('whatsapp_solicitudes');
        $this->assertStringContainsString('¿A qué factura o boleta', $this->enviados()[0]['text']);
    }

    public function test_a_guide_asks_for_the_missing_data_and_completes_it_with_the_next_message(): void
    {
        Http::fake([self::WHATSAPP => Http::response(['id' => 'x'], 201)]);
        $transporte = $this->mock(SunatTransporte::class);
        $transporte->shouldReceive('enviarGuia')->once()->andReturn((new SummaryResult)->setSuccess(true)->setTicket('ticket-gre'));
        $transporte->shouldReceive('consultarGuia')->once()->andReturn((new StatusResult)->setSuccess(true)->setCode('0')
            ->setCdrResponse((new CdrResponse)->setCode('0')->setDescription('Aceptada')->setReference('https://sunat.example/qr'))->setCdrZip('PK-cdr'));
        $this->serie(Serie::TIPO_GUIA_REMISION, 'T001');
        $this->conectado();
        Http::fake(['https://apiperu.dev/api/ruc' => Http::response(['success' => true, 'data' => ['nombre_o_razon_social' => 'CLIENTE SAC']])]);
        $guia = [
            'accion' => 'emitir',
            'tipo_documento' => 'guia',
            'cliente_documento' => '20601030013',
            'items' => [['descripcion' => 'MEMORIA USB', 'cantidad' => 10, 'precio_unitario' => 0, 'es_servicio' => false, 'unidad_medida' => 'NIU']],
            'guia' => ['motivo_traslado' => '01', 'llegada_direccion' => 'AV. PERU 1', 'llegada_ubigeo' => '150101'],
        ];
        $this->geminiEntiende($guia, array_replace_recursive($guia, ['guia' => ['peso_total_kg' => 3.5, 'modalidad' => 'privado', 'vehiculo_m1l' => true]]));

        $this->llega('Guía de remisión para el RUC 20601030013 de 10 memorias USB a Av. Perú 1, Lima');

        $this->assertDatabaseEmpty('whatsapp_solicitudes');
        $pregunta = $this->enviados()[0]['text'];
        $this->assertStringContainsString('El *peso total* en kilos', $pregunta);
        $this->assertStringContainsString('*privado*', $pregunta);

        $this->llega('Pesa 3.5 kilos y va en mi auto');

        $this->assertStringContainsString('Para la guía de remisión me falta', $this->loQueVioGemini(2));
        $solicitud = WhatsappSolicitud::query()->sole();
        $this->assertSame([WhatsappSolicitud::TIPO_GUIA, 3.5, '150101'], [$solicitud->tipo, $solicitud->datos['peso_total'], $solicitud->datos['llegada']['ubigeo']]);

        $this->llega('SI');

        $emitida = GuiaRemision::query()->sole();
        $this->assertSame([Comprobante::ESTADO_ACEPTADO, '20601030013', $emitida->id], [$emitida->estado, $emitida->destinatario_numero_documento, $solicitud->refresh()->guia_remision_id]);
        $this->assertSame("{$emitida->nombre_archivo}.pdf", $this->enviados()[4]['pdf']['filename']);
    }
}
