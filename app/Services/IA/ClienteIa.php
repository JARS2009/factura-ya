<?php

declare(strict_types=1);

namespace App\Services\IA;

use App\Models\IaApiKey;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cliente de IA con rotación de claves (tabla central `ia_api_keys`).
 *
 * Prueba las claves por prioridad. Si una llega a su límite (429) se marca agotada:
 *  - límite diario → hasta la medianoche del Pacífico (cuando Google reinicia el cupo)
 *  - límite por minuto → los segundos que indique el proveedor (o 60 s)
 * y se pasa a la siguiente. Si la clave es inválida queda bloqueada un día y se muestra el error.
 *
 * Proveedores: Gemini (API de Google AI Studio) y cualquiera compatible con OpenAI
 * (Groq, Mistral, OpenRouter, DeepSeek...) indicando su base_url. Los audios solo los
 * entiende Gemini: con audio, las claves de otros proveedores se saltan.
 */
class ClienteIa
{
    private const TIMEOUT = 120;

    private const GEMINI_URL = 'https://generativelanguage.googleapis.com/v1beta';

    /**
     * Pide una respuesta JSON.
     *
     * @param  array<string, mixed>  $esquema  JSON Schema simple (type/properties/items/required)
     * @param  array{base64: string, mimetype: string}|null  $audio  Nota de voz que acompaña al texto.
     * @return array{datos: array<mixed>, modelo: string, clave: string, tokens: int}
     */
    public function json(string $sistema, string $usuario, array $esquema, ?array $audio = null): array
    {
        $errores = [];

        foreach (IaApiKey::disponibles()->get() as $clave) {
            if ($audio !== null && $clave->proveedor !== 'gemini') {
                continue;
            }

            try {
                $respuesta = $clave->proveedor === 'gemini'
                    ? $this->gemini($clave, $sistema, $usuario, $esquema, $audio)
                    : $this->openai($clave, $sistema, $usuario);
            } catch (ConnectionException $e) {
                $clave->registrarError('Sin conexión: '.$e->getMessage(), now()->addMinutes(2));
                $errores[] = "{$clave->nombre}: sin conexión";

                continue;
            }

            if ($respuesta->successful()) {
                [$texto, $tokens] = $clave->proveedor === 'gemini'
                    ? [$respuesta->json('candidates.0.content.parts.0.text'), (int) $respuesta->json('usageMetadata.totalTokenCount', 0)]
                    : [$respuesta->json('choices.0.message.content'), (int) $respuesta->json('usage.total_tokens', 0)];

                $clave->registrarUso($tokens);
                $datos = $this->decodificar((string) $texto);

                if ($datos === null) {
                    $clave->registrarError('La IA no devolvió un JSON válido.');
                    $errores[] = "{$clave->nombre}: respuesta inválida";

                    continue;
                }

                return ['datos' => $datos, 'modelo' => $clave->modelo, 'clave' => $clave->nombre, 'tokens' => $tokens];
            }

            [$hasta, $motivo] = $this->bloqueo($respuesta);
            $clave->registrarError($motivo, $hasta);
            $errores[] = "{$clave->nombre}: {$motivo}";

            Log::warning('[IA] Clave no disponible, se prueba la siguiente', [
                'clave' => $clave->nombre, 'status' => $respuesta->status(), 'hasta' => $hasta?->toDateTimeString(),
            ]);
        }

        throw new SinClavesDisponiblesException($errores
            ? 'Ninguna clave de IA respondió: '.implode(' | ', $errores)
            : 'No hay claves de IA disponibles (todas agotadas o inactivas).');
    }

    /**
     * Prueba una clave sin tocar su estado de agotada.
     *
     * @return array{ok: bool, mensaje: string, tokens?: int}
     */
    public function probar(IaApiKey $clave): array
    {
        $esquema = ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean']], 'required' => ['ok']];

        try {
            $respuesta = $clave->proveedor === 'gemini'
                ? $this->gemini($clave, 'Responde solo con JSON.', 'Devuelve {"ok": true}', $esquema)
                : $this->openai($clave, 'Responde solo con JSON.', 'Devuelve {"ok": true}');
        } catch (Throwable $e) {
            return ['ok' => false, 'mensaje' => 'Sin conexión: '.$e->getMessage()];
        }

        if ($respuesta->successful()) {
            $tokens = (int) ($respuesta->json('usageMetadata.totalTokenCount') ?? $respuesta->json('usage.total_tokens') ?? 0);
            $clave->registrarUso($tokens);
            $clave->forceFill(['agotada_hasta' => null, 'ultimo_error' => null, 'ultimo_error_at' => null])->save();

            return ['ok' => true, 'mensaje' => "Responde correctamente ({$clave->modelo}).", 'tokens' => $tokens];
        }

        [, $motivo] = $this->bloqueo($respuesta);

        return ['ok' => false, 'mensaje' => $motivo];
    }

    /**
     * @param  array<string, mixed>  $esquema
     * @param  array{base64: string, mimetype: string}|null  $audio
     */
    private function gemini(IaApiKey $clave, string $sistema, string $usuario, array $esquema, ?array $audio = null): Response
    {
        $partes = [['text' => $usuario]];

        if ($audio !== null) {
            $partes[] = ['inline_data' => ['mime_type' => $audio['mimetype'], 'data' => $audio['base64']]];
        }

        return Http::timeout(self::TIMEOUT)
            ->withHeaders(['x-goog-api-key' => $clave->api_key])
            ->post(self::GEMINI_URL.'/models/'.rawurlencode($clave->modelo).':generateContent', [
                'systemInstruction' => ['parts' => [['text' => $sistema]]],
                'contents' => [['role' => 'user', 'parts' => $partes]],
                'generationConfig' => [
                    'temperature' => 0.1,
                    'responseMimeType' => 'application/json',
                    'responseSchema' => $esquema,
                ],
            ]);
    }

    private function openai(IaApiKey $clave, string $sistema, string $usuario): Response
    {
        $base = rtrim((string) ($clave->base_url ?: 'https://api.groq.com/openai/v1'), '/');

        return Http::timeout(self::TIMEOUT)
            ->withToken($clave->api_key)
            ->post($base.'/chat/completions', [
                'model' => $clave->modelo,
                'temperature' => 0.1,
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    ['role' => 'system', 'content' => $sistema],
                    ['role' => 'user', 'content' => $usuario],
                ],
            ]);
    }

    /**
     * Hasta cuándo saltar la clave según el error.
     *
     * @return array{0: ?CarbonImmutable, 1: string}
     */
    private function bloqueo(Response $respuesta): array
    {
        $status = $respuesta->status();
        $cuerpo = $respuesta->body();
        $mensaje = (string) ($respuesta->json('error.message') ?? $respuesta->json('message') ?? mb_strimwidth($cuerpo, 0, 300, '…'));
        $ahora = CarbonImmutable::now();

        if ($status === 429) {
            if (preg_match('/per ?day|PerDay|RPD|TPD|daily/i', $cuerpo)) {
                // Google reinicia el cupo diario a medianoche hora del Pacífico
                $reinicio = CarbonImmutable::now('America/Los_Angeles')->addDay()->startOfDay()->setTimezone(config('app.timezone'));

                return [$reinicio, 'Límite diario alcanzado'];
            }

            $segundos = $this->segundosEspera($respuesta) ?? 60;

            return [$ahora->addSeconds(max(5, $segundos)), "Límite por minuto alcanzado (espera {$segundos} s)"];
        }

        if (in_array($status, [400, 401, 403, 404], true)) {
            // Clave inválida, sin permiso o modelo inexistente: no insistir hasta que se corrija
            return [$ahora->addDay(), "Error {$status}: {$mensaje}"];
        }

        return [$ahora->addMinutes(2), "Error {$status}: {$mensaje}"];
    }

    private function segundosEspera(Response $respuesta): ?int
    {
        if ($respuesta->header('retry-after') !== '') {
            return (int) ceil((float) $respuesta->header('retry-after'));
        }

        foreach ((array) $respuesta->json('error.details', []) as $detalle) {
            if (isset($detalle['retryDelay']) && preg_match('/([\d.]+)s/', (string) $detalle['retryDelay'], $m)) {
                return (int) ceil((float) $m[1]);
            }
        }

        return null;
    }

    /**
     * @return array<mixed>|null
     */
    private function decodificar(string $texto): ?array
    {
        $texto = trim($texto);

        // Algunos modelos envuelven el JSON en ```json ... ```
        if (str_starts_with($texto, '```')) {
            $texto = preg_replace('/^```(?:json)?\s*|\s*```$/', '', $texto);
        }

        $datos = json_decode((string) $texto, true);

        return is_array($datos) ? $datos : null;
    }

    /**
     * Modelos que el proveedor habilita para una clave (solo los que generan texto).
     *
     * @return list<array{id: string, nombre: string, descripcion: ?string, contexto: ?int}>
     */
    public function modelos(string $proveedor, string $apiKey, ?string $baseUrl = null): array
    {
        $modelos = [];

        if ($proveedor === 'gemini') {
            $respuesta = Http::timeout(20)
                ->withHeaders(['x-goog-api-key' => $apiKey])
                ->get(self::GEMINI_URL.'/models', ['pageSize' => 1000])
                ->throw();

            foreach ((array) $respuesta->json('models', []) as $modelo) {
                $id = str_replace('models/', '', (string) ($modelo['name'] ?? ''));

                // Solo los que generan texto; los de imagen, voz o embeddings no sirven para esto.
                if (! in_array('generateContent', (array) ($modelo['supportedGenerationMethods'] ?? []), true)
                    || preg_match('/(embedding|imagen|image|tts|native-audio|veo|aqa|learnlm|robotics|computer-use)/i', $id)) {
                    continue;
                }

                $modelos[] = [
                    'id' => $id,
                    'nombre' => (string) ($modelo['displayName'] ?? $id),
                    'descripcion' => isset($modelo['description']) ? (string) $modelo['description'] : null,
                    'contexto' => isset($modelo['inputTokenLimit']) ? (int) $modelo['inputTokenLimit'] : null,
                ];
            }

            // Los estables primero.
            usort($modelos, static fn (array $a, array $b): int => [self::esPrueba($a['id']), $a['id']] <=> [self::esPrueba($b['id']), $b['id']]);

            return $modelos;
        }

        $base = rtrim($baseUrl ?: 'https://api.groq.com/openai/v1', '/');
        $respuesta = Http::timeout(20)->withToken($apiKey)->get($base.'/models')->throw();

        foreach ((array) $respuesta->json('data', []) as $modelo) {
            $modelos[] = [
                'id' => (string) $modelo['id'],
                'nombre' => (string) $modelo['id'],
                'descripcion' => null,
                'contexto' => isset($modelo['context_window']) ? (int) $modelo['context_window'] : null,
            ];
        }

        usort($modelos, static fn (array $a, array $b): int => $a['id'] <=> $b['id']);

        return $modelos;
    }

    private static function esPrueba(string $id): int
    {
        return str_contains($id, 'preview') || str_contains($id, 'exp') ? 1 : 0;
    }

    /**
     * Modelos sugeridos al crear una clave.
     *
     * @return array<string, list<string>>
     */
    public static function modelosSugeridos(): array
    {
        return [
            'gemini' => ['gemini-2.5-flash', 'gemini-2.5-flash-lite', 'gemini-2.5-pro'],
            'openai' => ['openai/gpt-oss-120b', 'llama-3.3-70b-versatile', 'mistral-small-latest'],
        ];
    }
}
