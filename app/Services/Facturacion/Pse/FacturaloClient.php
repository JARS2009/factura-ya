<?php

declare(strict_types=1);

namespace App\Services\Facturacion\Pse;

use App\Models\PlatformSetting;
use App\Services\Platform\PlatformSettingService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Cliente HTTP de la API v3 de Facturalo (https://docs.facturalo.pe). Pruebas y producción usan la
 * misma URL: el entorno lo decide el token que se envía.
 */
class FacturaloClient
{
    private const TIMEOUT_DEFAULT = 30;

    private const TIMEOUT_ALTA_PSE = 210;

    public function __construct(private readonly PlatformSettingService $settings) {}

    /**
     * Petición con el token de la cuenta de la plataforma: gestiona empresas y el Alta PSE.
     *
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     *
     * @throws ConnectionException
     * @throws FacturaloException
     */
    public function cuenta(string $method, string $path, ?array $body = null, int $timeout = self::TIMEOUT_DEFAULT): array
    {
        $token = $this->settings->token(PlatformSetting::FACTURALO_TOKEN);

        if ($token === '') {
            throw new FacturaloException('El PSE aún no está habilitado en la plataforma. Contacta a tu proveedor.');
        }

        return $this->request($method, $path, $token, $body, $timeout);
    }

    /**
     * Petición con el token indicado; los comprobantes usan el de la empresa, tal cual en Authorization.
     *
     * @param  array<string, mixed>|null  $body
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     *
     * @throws ConnectionException
     * @throws FacturaloException
     */
    public function request(
        string $method,
        string $path,
        #[\SensitiveParameter] string $token,
        ?array $body = null,
        int $timeout = self::TIMEOUT_DEFAULT,
        array $headers = [],
    ): array {
        $response = Http::baseUrl($this->baseUrl())
            ->withHeaders(['Authorization' => $token] + $headers)
            ->acceptJson()
            ->connectTimeout(10)
            ->timeout($timeout)
            ->send($method, ltrim($path, '/'), $body === null ? [] : ['json' => $body]);

        $json = $response->json();
        $json = is_array($json) ? $json : [];

        if ($response->successful()) {
            return $json;
        }

        throw new FacturaloException($this->mensajeError($json, $response->status()), $response->status(), $json);
    }

    /** XML o CDR de un documento o una guía. Devuelve null si todavía no está disponible. */
    public function descargar(string $documentoId, string $extension, #[\SensitiveParameter] string $token, string $recurso = 'documentos'): ?string
    {
        try {
            // La URL se arma aquí: el token solo viaja al host configurado de la API.
            $response = Http::withHeaders(['Authorization' => $token])
                ->connectTimeout(10)
                ->timeout(self::TIMEOUT_DEFAULT)
                ->get($this->baseUrl()."/{$recurso}/".rawurlencode($documentoId).'.'.$extension);
        } catch (ConnectionException) {
            return null;
        }

        return $response->successful() && $response->body() !== '' ? $response->body() : null;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ConnectionException
     * @throws FacturaloException
     */
    public function altaPse(
        string $empresaId,
        #[\SensitiveParameter] string $usuario,
        #[\SensitiveParameter] string $clave,
        ?string $fechaInicio,
    ): array {
        $body = array_filter(
            ['solUsuario' => $usuario, 'solClave' => $clave, 'fechaInicio' => $fechaInicio],
            static fn (?string $valor): bool => $valor !== null && $valor !== '',
        );

        try {
            return $this->cuenta('POST', "empresas/{$empresaId}/alta-pse", $body, self::TIMEOUT_ALTA_PSE);
        } catch (FacturaloException $e) {
            // credenciales_invalidas, error_sunat y captcha_requerido llegan como 422/502 con `estado`.
            if (isset($e->respuesta['estado'])) {
                return $e->respuesta;
            }

            throw $e;
        }
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.facturalo.base_url'), '/');
    }

    /** @param array<string, mixed> $json */
    private function mensajeError(array $json, int $status): string
    {
        $mensaje = (string) ($json['message'] ?? "Facturalo respondió HTTP {$status}.");
        $errores = $json['errors'] ?? null;

        if (is_array($errores) && $errores !== []) {
            $primero = reset($errores);
            $detalle = is_array($primero) ? (string) reset($primero) : (string) $primero;

            if ($detalle !== '') {
                $mensaje .= ' '.$detalle;
            }
        }

        return $mensaje;
    }
}
