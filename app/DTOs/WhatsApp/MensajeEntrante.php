<?php

declare(strict_types=1);

namespace App\DTOs\WhatsApp;

/** Mensaje que llegó al número de la plataforma: texto o nota de voz. */
final readonly class MensajeEntrante
{
    public const TIPO_TEXTO = 'text';

    public const TIPO_AUDIO = 'audio';

    /** @param array{base64: string, mimetype: string}|null $audio */
    public function __construct(
        public string $id,
        public string $telefono,
        public string $tipo,
        public ?string $texto,
        public ?array $audio,
    ) {}

    /** @param array<string, mixed> $datos Validados por el webhook. */
    public static function from(array $datos): self
    {
        return new self(
            id: (string) $datos['id'],
            telefono: (string) $datos['phone'],
            tipo: (string) $datos['type'],
            texto: isset($datos['text']) ? trim((string) $datos['text']) : null,
            audio: isset($datos['audio']['base64']) ? [
                'base64' => (string) $datos['audio']['base64'],
                'mimetype' => (string) $datos['audio']['mimetype'],
            ] : null,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'phone' => $this->telefono,
            'type' => $this->tipo,
            'text' => $this->texto,
            'audio' => $this->audio,
        ];
    }

    public function esAudio(): bool
    {
        return $this->tipo === self::TIPO_AUDIO;
    }
}
