<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Models\PlatformSetting;
use App\Services\Platform\PlatformSettingService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Envía mensajes por el servicio de WhatsApp de la plataforma (un solo número).
 * La clave de su API se guarda en el panel central; también firma los mensajes que llegan.
 */
class WhatsAppClient
{
    public function __construct(private readonly PlatformSettingService $settings) {}

    public function clave(): string
    {
        return $this->settings->token(PlatformSetting::WHATSAPP_TOKEN);
    }

    /** True si la firma corresponde al cuerpo crudo del webhook. */
    public function firmaValida(string $cuerpo, string $firma): bool
    {
        $clave = $this->clave();

        return $clave !== '' && $firma !== '' && hash_equals(hash_hmac('sha256', $cuerpo, $clave), $firma);
    }

    /** @throws WhatsAppException */
    public function enviarTexto(string $telefono, string $texto): void
    {
        $this->enviar(['to' => $telefono, 'text' => $texto]);
    }

    /**
     * PDF, XML o ZIP como documento, con un texto opcional debajo.
     *
     * @throws WhatsAppException
     */
    public function enviarArchivo(string $telefono, string $contenido, string $nombre, string $mimetype, ?string $texto = null): void
    {
        $archivo = ['base64' => base64_encode($contenido), 'filename' => $nombre];

        $this->enviar(array_filter([
            'to' => $telefono,
            'text' => $texto,
            ...($mimetype === 'application/pdf'
                ? ['pdf' => $archivo]
                : ['document' => $archivo + ['mimetype' => $mimetype]]),
        ], fn (mixed $valor): bool => $valor !== null));
    }

    /**
     * @param  array<string, mixed>  $cuerpo
     *
     * @throws WhatsAppException
     */
    private function enviar(array $cuerpo): void
    {
        try {
            $respuesta = $this->cliente()->post('/v1/messages', $cuerpo);
        } catch (ConnectionException) {
            throw new WhatsAppException('El servicio de WhatsApp no responde.');
        }

        if ($respuesta->failed()) {
            throw new WhatsAppException((string) ($respuesta->json('error') ?? $respuesta->json('message') ?? 'WhatsApp no pudo enviar el mensaje.'));
        }
    }

    /** @throws WhatsAppException */
    private function cliente(): PendingRequest
    {
        $clave = $this->clave();

        if ($clave === '') {
            throw new WhatsAppException('WhatsApp no está configurado en la plataforma.');
        }

        return Http::baseUrl(rtrim((string) config('services.whatsapp.url'), '/'))
            ->withToken($clave)
            ->acceptJson()
            ->timeout((int) config('services.whatsapp.timeout'));
    }
}
