<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Models\Comprobante;
use App\Models\GuiaRemision;
use App\Models\User;
use App\Models\WhatsappMensaje;

/**
 * La conversación de un usuario por WhatsApp (dentro de su tenant). Todo lo que el asistente
 * dice pasa por aquí: se envía y queda guardado, junto con lo que el usuario pidió. Con eso
 * la IA entiende referencias como «esa factura» o completa una guía en varios mensajes.
 */
class ConversacionWhatsApp
{
    /** Mensajes recientes que se le muestran a la IA. */
    private const MENSAJES_DE_CONTEXTO = 14;

    /** Pasado este tiempo, la conversación empieza de cero. */
    private const HORAS_DE_CONTEXTO = 6;

    private const DOCUMENTOS_RECIENTES = 8;

    public function __construct(private readonly WhatsAppClient $whatsapp) {}

    /** @throws WhatsAppException */
    public function decir(User $user, string $telefono, string $texto): void
    {
        $this->whatsapp->enviarTexto($telefono, $texto);
        $this->registrar($user, WhatsappMensaje::ROL_ASISTENTE, $texto);
    }

    /** @throws WhatsAppException */
    public function enviarArchivo(string $telefono, string $contenido, string $nombre, string $mimetype): void
    {
        $this->whatsapp->enviarArchivo($telefono, $contenido, $nombre, $mimetype);
    }

    public function registrar(User $user, string $rol, string $texto): void
    {
        if (trim($texto) === '') {
            return;
        }

        WhatsappMensaje::query()->create(['user_id' => $user->id, 'rol' => $rol, 'texto' => mb_substr($texto, 0, 3000)]);
    }

    /** Los últimos mensajes, del más antiguo al más reciente, para darle contexto a la IA. */
    public function historial(User $user): string
    {
        $mensajes = WhatsappMensaje::query()
            ->where('user_id', $user->id)
            ->where('created_at', '>=', now()->subHours(self::HORAS_DE_CONTEXTO))
            ->latest('id')
            ->limit(self::MENSAJES_DE_CONTEXTO)
            ->get()
            ->reverse();

        return $mensajes
            ->map(fn (WhatsappMensaje $m): string => sprintf(
                '[%s] %s: %s',
                $m->created_at?->format('H:i'),
                $m->rol === WhatsappMensaje::ROL_USUARIO ? 'Usuario' : 'Asistente',
                $m->texto,
            ))
            ->implode("\n");
    }

    /** Lo último que emitió el usuario (por WhatsApp o desde el sistema), para resolver referencias. */
    public function documentosRecientes(User $user): string
    {
        $lineas = Comprobante::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(self::DOCUMENTOS_RECIENTES)
            ->get()
            ->map(fn (Comprobante $c): string => sprintf(
                '- %s %s · cliente %s %s · S/ %s · %s · %s',
                $c->nombreTipo(),
                "{$c->serie}-{$c->correlativo}",
                $c->cliente_numero_documento,
                $c->cliente_nombre,
                number_format((float) $c->mto_imp_venta, 2),
                $c->fecha_emision->format('d/m/Y H:i'),
                $c->estado,
            ));

        $guias = GuiaRemision::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(3)
            ->get()
            ->map(fn (GuiaRemision $g): string => sprintf(
                '- GUÍA DE REMISIÓN %s · destinatario %s · %s · %s',
                "{$g->serie}-{$g->correlativo}",
                $g->destinatario_nombre,
                $g->fecha_emision->format('d/m/Y H:i'),
                $g->estado,
            ));

        return $lineas->merge($guias)->implode("\n") ?: '(ninguno)';
    }
}
