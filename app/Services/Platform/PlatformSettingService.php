<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Models\PlatformSetting;

/**
 * Tokens de los servicios que usa toda la plataforma. Manda lo guardado en el panel central;
 * si no hay nada, se usa el valor del entorno (.env).
 */
class PlatformSettingService
{
    private const RESPALDOS = [
        PlatformSetting::FACTURALO_TOKEN => 'services.facturalo.user_token',
        PlatformSetting::APIPERU_TOKEN => 'services.apiperu.token',
        PlatformSetting::WHATSAPP_TOKEN => 'services.whatsapp.token',
    ];

    /** Devuelve una cadena vacía si no está configurado. */
    public function token(string $clave): string
    {
        return PlatformSetting::query()->find($clave)->value ?? (string) config(self::RESPALDOS[$clave]);
    }

    /**
     * Situación de cada token para el panel: nunca incluye su valor.
     *
     * @return array<string, array{origen: 'panel'|'entorno'|null, actualizado: string|null}>
     */
    public function estado(): array
    {
        // Sin la columna `value`: no hace falta descifrar nada para saber si está guardado.
        $guardados = PlatformSetting::query()->get(['key', 'updated_at'])->keyBy('key');

        $estado = [];

        foreach (self::RESPALDOS as $clave => $respaldo) {
            $guardado = $guardados->get($clave);

            $estado[$clave] = [
                'origen' => $guardado ? 'panel' : ((string) config($respaldo) !== '' ? 'entorno' : null),
                'actualizado' => $guardado?->updated_at?->toIso8601String(),
            ];
        }

        return $estado;
    }

    /**
     * Un campo vacío conserva lo que ya estaba guardado.
     *
     * @param  array<string, string|null>  $valores
     */
    public function guardar(array $valores): void
    {
        foreach (PlatformSetting::CLAVES as $clave) {
            if (filled($valores[$clave] ?? null)) {
                PlatformSetting::query()->updateOrCreate(['key' => $clave], ['value' => $valores[$clave]]);
            }
        }
    }

    public function quitar(string $clave): void
    {
        PlatformSetting::query()->whereKey($clave)->delete();
    }
}
