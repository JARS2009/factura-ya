<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

/** Números de WhatsApp: solo dígitos y con código de país (Perú por defecto). */
final class Telefono
{
    private const CODIGO_PERU = '51';

    /** Null si no parece un número válido. */
    public static function normalizar(?string $numero): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $numero) ?? '';

        // Celular peruano sin código de país: 9 dígitos que empiezan con 9.
        if (strlen($digitos) === 9 && str_starts_with($digitos, '9')) {
            return self::CODIGO_PERU.$digitos;
        }

        return strlen($digitos) >= 10 && strlen($digitos) <= 15 ? $digitos : null;
    }

    /** Para mostrar: +51 987 654 321. */
    public static function legible(string $numero): string
    {
        if (strlen($numero) === 11 && str_starts_with($numero, self::CODIGO_PERU)) {
            return '+51 '.implode(' ', str_split(substr($numero, 2), 3));
        }

        return '+'.$numero;
    }
}
