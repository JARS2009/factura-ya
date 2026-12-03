<?php

namespace Tests\Feature\Central;

use App\Jobs\ProcesarMensajeWhatsApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WhatsAppWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'http://facturaya.test/webhooks/whatsapp';

    private const CLAVE = 'wa_clave_de_prueba';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.whatsapp.token' => self::CLAVE]);
    }

    /** @param array<string, mixed> $cuerpo */
    private function enviar(array $cuerpo, ?string $firma = null): TestResponse
    {
        $json = json_encode($cuerpo, JSON_THROW_ON_ERROR);

        return $this->call('POST', self::URL, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WHATSAPP_FIRMA' => $firma ?? hash_hmac('sha256', $json, self::CLAVE),
        ], $json);
    }

    /** @return array<string, mixed> */
    private function mensaje(): array
    {
        return ['id' => 'msg-1', 'from' => '51987654321@c.us', 'phone' => '51987654321', 'type' => 'text', 'text' => 'Hola', 'timestamp' => 1];
    }

    public function test_a_message_with_a_wrong_signature_is_rejected(): void
    {
        Queue::fake([ProcesarMensajeWhatsApp::class]);

        $this->enviar($this->mensaje(), firma: hash_hmac('sha256', 'otro cuerpo', self::CLAVE))->assertUnauthorized();

        Queue::assertNotPushed(ProcesarMensajeWhatsApp::class);
    }

    public function test_a_signed_message_is_queued_once_even_if_the_service_retries(): void
    {
        Queue::fake([ProcesarMensajeWhatsApp::class]);

        $this->enviar($this->mensaje())->assertAccepted();
        $this->enviar($this->mensaje())->assertAccepted();

        Queue::assertPushed(ProcesarMensajeWhatsApp::class, 1);
        Queue::assertPushed(
            ProcesarMensajeWhatsApp::class,
            fn (ProcesarMensajeWhatsApp $job): bool => $job->mensaje['phone'] === '51987654321' && $job->mensaje['text'] === 'Hola',
        );
    }

    public function test_without_a_configured_key_nothing_is_accepted(): void
    {
        config(['services.whatsapp.token' => null]);
        Queue::fake([ProcesarMensajeWhatsApp::class]);

        $this->enviar($this->mensaje(), firma: hash_hmac('sha256', json_encode($this->mensaje()), ''))->assertUnauthorized();

        Queue::assertNotPushed(ProcesarMensajeWhatsApp::class);
    }

    public function test_an_audio_message_needs_its_content(): void
    {
        Queue::fake([ProcesarMensajeWhatsApp::class]);

        $this->enviar(['type' => 'audio'] + $this->mensaje())->assertUnprocessable();

        Queue::assertNotPushed(ProcesarMensajeWhatsApp::class);
    }
}
