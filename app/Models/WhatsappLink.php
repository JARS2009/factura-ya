<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * Número de WhatsApp de un usuario de un cliente. Vive en la base central: el mensaje llega
 * sin tenant y con el número se sabe en qué base entrar.
 *
 * @property int $id
 * @property string $telefono
 * @property string $tenant_id
 * @property int $user_id
 * @property CarbonImmutable|null $conectado_at Null mientras el usuario no responde SI.
 */
class WhatsappLink extends Model
{
    use CentralConnection;

    protected $fillable = ['telefono', 'tenant_id', 'user_id', 'conectado_at'];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'conectado_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function estaConectado(): bool
    {
        return $this->conectado_at !== null;
    }
}
