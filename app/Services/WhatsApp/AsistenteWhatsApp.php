<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\DTOs\WhatsApp\MensajeEntrante;
use App\Models\User;
use App\Models\WhatsappMensaje;
use App\Models\WhatsappSolicitud;
use App\Services\IA\SinClavesDisponiblesException;

/**
 * Conversación por WhatsApp de un usuario conectado (dentro de su tenant):
 * pide → la IA lo interpreta con el contexto → se muestra el detalle → SI emite, NO cancela.
 * Emite boletas, facturas, notas de crédito y débito y guías de remisión.
 *
 * @phpstan-import-type Pedido from InterpreteMensaje
 */
class AsistenteWhatsApp
{
    public function __construct(
        private readonly InterpreteMensaje $interprete,
        private readonly PreparadorComprobante $comprobantes,
        private readonly PreparadorNota $notas,
        private readonly PreparadorGuia $guias,
        private readonly EmisorWhatsApp $emisor,
        private readonly ConversacionWhatsApp $conversacion,
    ) {}

    public static function esAfirmativo(string $texto): bool
    {
        return (bool) preg_match('/^\s*(s[ií]+|confirm[oa]r?|ok|okey|dale|correcto|emit[ea]l?[oa]?|emitir|1)\s*[.!👍✅]*\s*$/iu', $texto);
    }

    public static function esNegativo(string $texto): bool
    {
        return (bool) preg_match('/^\s*(no|cancel[ao]r?|cancelalo|denegar|deniego|anular|anula|2)\s*[.!❌]*\s*$/iu', $texto);
    }

    public function atender(User $user, MensajeEntrante $mensaje): void
    {
        $telefono = $mensaje->telefono;
        $pendiente = WhatsappSolicitud::query()->vigentes()->where('user_id', $user->id)->latest('id')->first();
        $texto = (string) $mensaje->texto;

        // Un «SI» o «NO» escrito no necesita a la IA.
        if (! $mensaje->esAudio() && (self::esAfirmativo($texto) || self::esNegativo($texto))) {
            $this->conversacion->registrar($user, WhatsappMensaje::ROL_USUARIO, $texto);

            if (! $pendiente) {
                $this->conversacion->decir($user, $telefono, 'No tengo ningún documento esperando tu confirmación. Envíame lo que quieres emitir.');

                return;
            }

            self::esAfirmativo($texto)
                ? $this->emisor->confirmar($pendiente, $user, $telefono)
                : $this->emisor->cancelar($pendiente, $user, $telefono);

            return;
        }

        try {
            $pedido = $this->interprete->interpretar(
                $mensaje,
                $pendiente?->resumen,
                $this->conversacion->historial($user),
                $this->conversacion->documentosRecientes($user),
            );
        } catch (SinClavesDisponiblesException) {
            $this->conversacion->decir($user, $telefono, '⚠️ El asistente no está disponible en este momento. Inténtalo en unos minutos o emite desde FactuNext.');

            return;
        }

        // Lo que dijo queda en la conversación (de un audio, lo que se entendió).
        $this->conversacion->registrar($user, WhatsappMensaje::ROL_USUARIO, $mensaje->esAudio() ? "🎙️ {$pedido['transcripcion']}" : $texto);

        match ($pedido['accion']) {
            InterpreteMensaje::ACCION_CONFIRMAR => $pendiente
                ? $this->emisor->confirmar($pendiente, $user, $telefono)
                : $this->conversacion->decir($user, $telefono, 'No tengo ningún documento esperando tu confirmación.'),
            InterpreteMensaje::ACCION_CANCELAR => $pendiente
                ? $this->emisor->cancelar($pendiente, $user, $telefono)
                : $this->conversacion->decir($user, $telefono, 'No hay nada pendiente que cancelar.'),
            InterpreteMensaje::ACCION_EMITIR => $this->preparar($user, $pedido, $telefono, $mensaje->esAudio()),
            default => $this->conversacion->decir($user, $telefono, $pedido['respuesta'] !== '' ? $pedido['respuesta'] : $this->ayuda()),
        };
    }

    /** @param Pedido $pedido */
    private function preparar(User $user, array $pedido, string $telefono, bool $esAudio): void
    {
        $resultado = match ($pedido['tipo_documento']) {
            'nota_credito', 'nota_debito' => $this->notas->preparar($user, $pedido),
            'guia' => $this->guias->preparar($user, $pedido),
            default => $this->comprobantes->preparar($user, $pedido),
        };
        $escuchado = $esAudio && $pedido['transcripcion'] !== '' ? "🎙️ _{$pedido['transcripcion']}_\n\n" : '';

        if (is_string($resultado)) {
            $this->conversacion->decir($user, $telefono, $escuchado.$resultado);

            return;
        }

        // Solo una solicitud pendiente por usuario: la nueva reemplaza a la anterior.
        WhatsappSolicitud::query()
            ->where('user_id', $user->id)
            ->where('estado', WhatsappSolicitud::ESTADO_PENDIENTE)
            ->whereKeyNot($resultado->id)
            ->update(['estado' => WhatsappSolicitud::ESTADO_CANCELADA]);

        $this->conversacion->decir($user, $telefono, $escuchado.implode("\n", [
            'Estás por emitir:',
            '',
            $resultado->resumen,
            '',
            '¿Confirmas? Responde *SI* para emitir o *NO* para cancelar.',
            '_Vence en '.WhatsappSolicitud::MINUTOS_VIGENCIA.' minutos._',
        ]));
    }

    private function ayuda(): string
    {
        return implode("\n", [
            'Puedo emitir por ti boletas, facturas, notas de crédito y débito y guías de remisión. Escríbeme o mándame un audio, por ejemplo:',
            '',
            '• _Factura al RUC 20601030013 por 2 memorias USB a 35 soles_',
            '• _Emite una nota de crédito de esa factura_',
            '• _Guía de remisión de la F001-3, 12 kilos, en mi camioneta ABC123_',
            '',
            'Siempre te mostraré el detalle antes de emitir.',
        ]);
    }
}
