<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Un mensaje de la conversación por WhatsApp de un usuario, suyo o del asistente.
 *
 * @property int $id
 * @property int $user_id
 * @property string $rol
 * @property string $texto
 * @property CarbonImmutable|null $created_at
 */
class WhatsappMensaje extends Model
{
    public const ROL_USUARIO = 'usuario';

    public const ROL_ASISTENTE = 'asistente';

    public const UPDATED_AT = null;

    protected $table = 'whatsapp_mensajes';

    protected $fillable = ['user_id', 'rol', 'texto'];
}
