<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\BelongsToSucursal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Comprobante que la IA entendió de un mensaje de WhatsApp y que espera la confirmación
 * del usuario. Nada se emite sin esa confirmación.
 *
 * @property int $id
 * @property int $user_id
 * @property int $sucursal_id
 * @property string $tipo
 * @property string $estado
 * @property array<string, mixed> $datos Cuerpo de la emisión, con su clave_emision.
 * @property string $resumen
 * @property int|null $comprobante_id
 * @property int|null $guia_remision_id
 * @property CarbonImmutable $expira_at
 */
class WhatsappSolicitud extends Model implements BelongsToSucursal
{
    public const TIPO_COMPROBANTE = 'comprobante';

    public const TIPO_NOTA = 'nota';

    public const TIPO_GUIA = 'guia';

    public const ESTADO_PENDIENTE = 'pendiente';

    public const ESTADO_EMITIDA = 'emitida';

    public const ESTADO_CANCELADA = 'cancelada';

    public const ESTADO_FALLIDA = 'fallida';

    /** Minutos que se espera la confirmación. */
    public const MINUTOS_VIGENCIA = 15;

    protected $table = 'whatsapp_solicitudes';

    protected $fillable = ['user_id', 'sucursal_id', 'tipo', 'estado', 'datos', 'resumen', 'comprobante_id', 'guia_remision_id', 'expira_at'];

    protected function casts(): array
    {
        return [
            'datos' => 'array',
            'expira_at' => 'datetime',
        ];
    }

    public function getOwnerSucursalId(): int
    {
        return (int) $this->sucursal_id;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Sucursal, $this> */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    /**
     * Pendientes que todavía se pueden confirmar.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVigentes(Builder $query): Builder
    {
        return $query->where('estado', self::ESTADO_PENDIENTE)->where('expira_at', '>', now());
    }
}
