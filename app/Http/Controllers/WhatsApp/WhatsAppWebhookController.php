<?php

declare(strict_types=1);

namespace App\Http\Controllers\WhatsApp;

use App\DTOs\WhatsApp\MensajeEntrante;
use App\Http\Controllers\Controller;
use App\Jobs\ProcesarMensajeWhatsApp;
use App\Services\WhatsApp\WhatsAppClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Mensajes que llegan al número de WhatsApp de la plataforma. No hay sesión: solo se confía
 * en la firma HMAC del servicio. Se responde enseguida y el mensaje se procesa en la cola.
 */
class WhatsAppWebhookController extends Controller
{
    /** Notas de voz de hasta ~10 MB (en base64 ocupan 4/3). */
    private const MAXIMO_AUDIO_BASE64 = 14_000_000;

    public function __invoke(Request $request, WhatsAppClient $whatsapp): JsonResponse
    {
        // La firma se calcula sobre el cuerpo crudo, antes de interpretar el JSON.
        if (! $whatsapp->firmaValida($request->getContent(), (string) $request->header('X-WhatsApp-Firma'))) {
            return response()->json(['message' => 'Firma inválida.'], 401);
        }

        $validador = Validator::make($request->json()->all(), [
            'id' => ['required', 'string', 'max:200'],
            'phone' => ['required', 'string', 'regex:/^\d{8,15}$/'],
            'type' => ['required', Rule::in([MensajeEntrante::TIPO_TEXTO, MensajeEntrante::TIPO_AUDIO])],
            'text' => ['required_if:type,text', 'nullable', 'string', 'max:4000'],
            'audio' => ['required_if:type,audio', 'nullable', 'array'],
            'audio.base64' => ['required_with:audio', 'string', 'max:'.self::MAXIMO_AUDIO_BASE64],
            'audio.mimetype' => ['required_with:audio', 'string', 'regex:/^audio\/[a-z0-9.+-]+$/'],
        ]);

        if ($validador->fails()) {
            return response()->json(['message' => 'Mensaje inválido.'], 422);
        }

        $mensaje = MensajeEntrante::from($validador->validated());

        // El servicio reintenta si no recibe respuesta: un mensaje se procesa una sola vez.
        if (Cache::add("whatsapp:mensaje:{$mensaje->id}", true, now()->addDay())) {
            ProcesarMensajeWhatsApp::dispatch($mensaje->toArray());
        }

        return response()->json(['received' => true], 202);
    }
}
