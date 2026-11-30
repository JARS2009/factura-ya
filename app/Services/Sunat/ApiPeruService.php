<?php

declare(strict_types=1);

namespace App\Services\Sunat;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ApiPeruService
{
    private string $baseUrl;

    private string $token;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('services.apiperu.url', 'https://apiperu.dev/api'), '/');
        $this->token = (string) config('services.apiperu.token');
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

        if ($this->token === '') {
            return [
                'success' => false,
                'error' => 'La consulta de RUC no está configurada (falta APIPERU_TOKEN).',
            ];
        }

        try {
            $response = Http::withToken($this->token)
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

        if ($this->token === '') {
            return [
                'success' => false,
                'error' => 'La consulta de DNI no está configurada (falta APIPERU_TOKEN).',
            ];
        }

        try {
            $response = Http::withToken($this->token)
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
}
