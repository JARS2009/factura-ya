<?php

declare(strict_types=1);

namespace App\Jobs;

use App\DTOs\WhatsApp\MensajeEntrante;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WhatsappLink;
use App\Services\WhatsApp\AsistenteWhatsApp;
use App\Services\WhatsApp\VinculoWhatsAppService;
use App\Services\WhatsApp\WhatsAppClient;
use App\Services\WhatsApp\WhatsAppException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Atiende un mensaje de WhatsApp. Se despacha desde la base central: con el número se busca
 * el vínculo y se entra a la base del cliente al que pertenece el usuario.
 */
class ProcesarMensajeWhatsApp implements ShouldQueue
{
    use Queueable;

    /** Emitir un comprobante no se reintenta solo: el usuario puede volver a escribir. */
    public int $tries = 1;

    public int $timeout = 240;

    /** @param array<string, mixed> $mensaje */
    public function __construct(public readonly array $mensaje) {}

    public function handle(WhatsAppClient $whatsapp): void
    {
        $mensaje = MensajeEntrante::from($this->mensaje);
        $vinculo = WhatsappLink::query()->where('telefono', $mensaje->telefono)->first();

        // Un número desconocido no recibe respuesta: el número de la plataforma no es un chat público.
        if (! $vinculo) {
            return;
        }

        try {
            $this->atender($vinculo, $mensaje, $whatsapp);
        } catch (Throwable $e) {
            Log::error('No se pudo atender un mensaje de WhatsApp', [
                'tenant_id' => $vinculo->tenant_id,
                'user_id' => $vinculo->user_id,
                'error' => $e->getMessage(),
            ]);

            $this->responder($whatsapp, $mensaje->telefono, '⚠️ Tuvimos un problema al procesar tu mensaje. Inténtalo de nuevo en unos minutos.');
        }
    }

    private function atender(WhatsappLink $vinculo, MensajeEntrante $mensaje, WhatsAppClient $whatsapp): void
    {
        $tenant = $vinculo->tenant;

        if (! $tenant instanceof Tenant || ! $tenant->is_active || $tenant->estaVencido()) {
            $this->responder($whatsapp, $mensaje->telefono, 'Tu cuenta de FactuNext no está activa. Comunícate con tu proveedor para renovarla.');

            return;
        }

        $tenant->run(function () use ($vinculo, $mensaje, $whatsapp): void {
            $user = User::query()->find($vinculo->user_id);

            if (! $user || ! $user->is_active) {
                $this->responder($whatsapp, $mensaje->telefono, 'Tu usuario de FactuNext está desactivado.');

                return;
            }

            if (! $vinculo->estaConectado()) {
                $this->terminarVinculo($vinculo, $user, $mensaje, $whatsapp);

                return;
            }

            app(AsistenteWhatsApp::class)->atender($user, $mensaje);
        });
    }

    /** Hasta que responda SI, el número no puede emitir. */
    private function terminarVinculo(WhatsappLink $vinculo, User $user, MensajeEntrante $mensaje, WhatsAppClient $whatsapp): void
    {
        $servicio = app(VinculoWhatsAppService::class);

        if (! $mensaje->esAudio() && AsistenteWhatsApp::esAfirmativo((string) $mensaje->texto)) {
            $servicio->confirmar($vinculo, $user);
            $this->responder($whatsapp, $mensaje->telefono, $servicio->mensajeDeBienvenida($user));

            return;
        }

        $this->responder($whatsapp, $mensaje->telefono, 'Para conectar este número con FactuNext responde *SI*.');
    }

    private function responder(WhatsAppClient $whatsapp, string $telefono, string $texto): void
    {
        try {
            $whatsapp->enviarTexto($telefono, $texto);
        } catch (WhatsAppException $e) {
            Log::warning('No se pudo responder por WhatsApp', ['error' => $e->getMessage()]);
        }
    }
}
