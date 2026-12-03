<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Models\Tenant;
use App\Models\User;
use App\Models\WhatsappLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Une el número de WhatsApp de un usuario con su cuenta. El usuario confirma respondiendo SI
 * desde ese número, así se comprueba que el teléfono es suyo.
 *
 * Se usa dentro del tenant: el usuario es de su base y el vínculo, de la central.
 */
class VinculoWhatsAppService
{
    public function __construct(private readonly WhatsAppClient $whatsapp) {}

    /**
     * Registra el número como pendiente y le escribe para que confirme.
     *
     * @throws ValidationException
     * @throws WhatsAppException
     */
    public function conectar(User $user): void
    {
        $telefono = Telefono::normalizar($user->telefono);

        if ($telefono === null) {
            throw ValidationException::withMessages(['telefono' => 'Registra primero un número de celular válido para el usuario.']);
        }

        $tenant = $this->tenant();
        $otro = WhatsappLink::query()->where('telefono', $telefono)->first();

        if ($otro && ($otro->tenant_id !== $tenant->id || $otro->user_id !== $user->id)) {
            throw ValidationException::withMessages(['telefono' => 'Este número ya está conectado a otro usuario.']);
        }

        DB::connection(config('tenancy.database.central_connection'))->transaction(function () use ($tenant, $user, $telefono): void {
            WhatsappLink::query()->where('tenant_id', $tenant->id)->where('user_id', $user->id)->delete();
            WhatsappLink::query()->create([
                'telefono' => $telefono,
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'conectado_at' => null,
            ]);
        });

        $user->forceFill(['whatsapp_conectado_at' => null])->save();

        $this->whatsapp->enviarTexto($telefono, implode("\n", [
            "Hola *{$this->primerNombre($user)}* 👋",
            '',
            "Este número se va a conectar con tu usuario de *FactuNext* ({$tenant->name}) para emitir comprobantes por WhatsApp.",
            '',
            'Responde *SI* para confirmar.',
        ]));
    }

    /** El usuario respondió SI desde su número. */
    public function confirmar(WhatsappLink $vinculo, User $user): void
    {
        $vinculo->update(['conectado_at' => now()]);
        $user->forceFill(['whatsapp_conectado_at' => now()])->save();
    }

    /** Quita el vínculo; el número deja de poder emitir. */
    public function desconectar(User $user): void
    {
        WhatsappLink::query()->where('tenant_id', $this->tenant()->id)->where('user_id', $user->id)->delete();
        $user->forceFill(['whatsapp_conectado_at' => null])->save();
    }

    public function mensajeDeBienvenida(User $user): string
    {
        return implode("\n", [
            "✅ ¡Listo, *{$this->primerNombre($user)}*! Tu número quedó conectado.",
            '',
            'Escríbeme o mándame un audio con lo que quieres emitir. Por ejemplo:',
            '_Emite una factura al RUC 20601030013 por venta de 2 memorias USB a 35 soles cada una_',
            '',
            'Antes de emitir siempre te muestro el detalle para que lo confirmes.',
        ]);
    }

    /** RENIEC da «APELLIDOS, NOMBRES»: se saluda con el primer nombre. */
    private function primerNombre(User $user): string
    {
        $nombres = str_contains($user->name, ',') ? trim(explode(',', $user->name, 2)[1]) : trim($user->name);

        return mb_convert_case(explode(' ', $nombres)[0] ?: $user->name, MB_CASE_TITLE);
    }

    private function tenant(): Tenant
    {
        $tenant = tenant();

        abort_unless($tenant instanceof Tenant, 500, 'Se necesita un cliente activo.');

        return $tenant;
    }
}
