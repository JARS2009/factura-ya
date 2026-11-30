<?php

declare(strict_types=1);

namespace App\Services\Sunat;

use App\Models\PlatformSetting;
use App\Services\Platform\PlatformSettingService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ApiPeruService
{
    private string $baseUrl;

    private ?string $token = null;

    public function __construct(private readonly PlatformSettingService $settings)
    {
        $this->baseUrl = rtrim((string) config('services.apiperu.url', 'https://apiperu.dev/api'), '/');
    }

    private function token(): string
    {
        return $this->token ??= $this->settings->token(PlatformSetting::APIPERU_TOKEN);
    }

    /**
     * Consulta datos de una empresa por RUC (11 dígitos) en SUNAT.
     *
     * @return array{success: bool, data?: array<string, mixed>, message?: string, error?: string}
     */
    public function consultarRuc(string $ruc): array
    {
        $ruc = trim($ruc);

        if (strlen($ruc) !== 11 || ! ctype_digit($ruc)) {
            return [
                'success' => false,
                'error' => 'El RUC debe contener exactamente 11 dígitos numéricos.',
            ];
        }

        if ($this->token() === '') {
            return [
                'success' => false,
                'error' => 'La consulta de RUC no está configurada: falta el token de ApiPeru en la plataforma.',
            ];
        }

        try {
            $response = Http::withToken($this->token())
                ->timeout(10)
                ->post("{$this->baseUrl}/ruc", ['ruc' => $ruc]);

            if ($response->successful()) {
                /** @var array{success: bool, data?: array<string, mixed>, message?: string, error?: string} $json */
                $json = $response->json();

                return $json;
            }

            Log::warning('ApiPeru RUC lookup failed', [
                'status' => $response->status(),
            ]);

            return [
                'success' => false,
                'error' => 'No se encontraron datos para el RUC proporcionado.',
            ];
        } catch (ConnectionException $e) {
            Log::error('ApiPeru RUC connection error', ['error' => $e->getMessage()]);

            return [
                'success' => false,
                'error' => 'Error de conexión con el servicio de consulta RUC.',
            ];
        } catch (\Throwable $e) {
            Log::error('ApiPeru RUC unexpected error', ['error' => $e->getMessage()]);

            return [
                'success' => false,
                'error' => 'Error inesperado al consultar RUC.',
            ];
        }
    }

    /**
     * Consulta datos de una persona por DNI (8 dígitos) en RENIEC.
     *
     * @return array{success: bool, data?: array<string, mixed>, message?: string, error?: string}
     */
    public function consultarDni(string $dni): array
    {
        $dni = trim($dni);

        if (strlen($dni) !== 8 || ! ctype_digit($dni)) {
            return [
                'success' => false,
                'error' => 'El DNI debe contener exactamente 8 dígitos numéricos.',
            ];
        }

        if ($this->token() === '') {
            return [
                'success' => false,
                'error' => 'La consulta de DNI no está configurada: falta el token de ApiPeru en la plataforma.',
            ];
        }

        try {
            $response = Http::withToken($this->token())
                ->timeout(10)
                ->post("{$this->baseUrl}/dni", ['dni' => $dni]);

            if ($response->successful()) {
                /** @var array{success: bool, data?: array<string, mixed>, message?: string, error?: string} $json */
                $json = $response->json();

                return $json;
            }

            Log::warning('ApiPeru DNI lookup failed', [
                'status' => $response->status(),
            ]);

            return [
                'success' => false,
                'error' => 'No se encontraron datos para el DNI proporcionado.',
            ];
        } catch (ConnectionException $e) {
            Log::error('ApiPeru DNI connection error', ['error' => $e->getMessage()]);

            return [
                'success' => false,
                'error' => 'Error de conexión con el servicio de consulta DNI.',
            ];
        } catch (\Throwable $e) {
            Log::error('ApiPeru DNI unexpected error', ['error' => $e->getMessage()]);

            return [
                'success' => false,
                'error' => 'Error inesperado al consultar DNI.',
            ];
        }
    }

    /**
     * Ficha del RUC tomada de SUNAT: nombre, estado, condición y domicilio fiscal.
     *
     * @return array{success: bool, data?: array<mixed>, error?: string, status?: int}
     */
    public function consultarRucSunat(string $ruc): array
    {
        return $this->consultar('ruc-sunat', ['ruc' => $ruc], 'SUNAT no tiene ese RUC.');
    }

    /**
     * Establecimientos anexos declarados por un RUC (no incluye el domicilio fiscal).
     *
     * @return array{success: bool, data?: array<mixed>, error?: string, status?: int}
     */
    public function consultarEstablecimientos(string $ruc): array
    {
        return $this->consultar('ruc-establecimientos-anexos', ['ruc' => $ruc], 'El RUC no tiene establecimientos anexos.');
    }

    /**
     * Ficha de un vehículo. No está en el plan gratuito de ApiPeru.
     *
     * @return array{success: bool, data?: array<mixed>, error?: string, status?: int}
     */
    public function consultarPlaca(string $placa): array
    {
        return $this->consultar('placa', ['placa' => $placa], 'No hay información de esa placa.');
    }

    /**
     * Titular de una licencia de conducir. No está en el plan gratuito de ApiPeru.
     *
     * @return array{success: bool, data?: array<mixed>, error?: string, status?: int}
     */
    public function consultarLicencia(string $licencia): array
    {
        return $this->consultar('licencia-conducir', ['num_licencia' => $licencia], 'No hay información de esa licencia.');
    }

    /**
     * Ni el dato consultado ni la respuesta se escriben en los logs.
     *
     * @param  array<string, string>  $cuerpo
     * @return array{success: bool, data?: array<mixed>, error?: string, status?: int}
     */
    private function consultar(string $ruta, array $cuerpo, string $noEncontrado): array
    {
        if ($this->token() === '') {
            return ['success' => false, 'error' => 'La consulta no está configurada: falta el token de ApiPeru en la plataforma.'];
        }

        try {
            $respuesta = Http::withToken($this->token())->acceptJson()->timeout(10)->post("{$this->baseUrl}/{$ruta}", $cuerpo);
        } catch (ConnectionException) {
            Log::warning('ApiPeru sin conexión', ['consulta' => $ruta]);

            return ['success' => false, 'error' => 'El servicio de consulta no respondió. Intenta de nuevo.'];
        }

        $datos = $respuesta->json('data');

        if ($respuesta->successful() && $respuesta->json('success') === true && is_array($datos)) {
            return ['success' => true, 'data' => $datos];
        }

        $estado = $respuesta->status();

        if ($estado === 404 || $respuesta->successful()) {
            return ['success' => false, 'error' => $noEncontrado, 'status' => 404];
        }

        Log::warning('ApiPeru rechazó una consulta', ['consulta' => $ruta, 'status' => $estado]);

        return [
            'success' => false,
            'status' => $estado,
            'error' => match (true) {
                $estado === 400 => 'El dato consultado no tiene un formato válido.',
                in_array($estado, [401, 402, 403, 429], true) => 'ApiPeru no permitió la consulta: revisa el token, el plan y las consultas disponibles.',
                default => 'El servicio de consulta no está disponible. Intenta de nuevo.',
            },
        ];
    }
}
