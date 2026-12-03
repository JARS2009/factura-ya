<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * Dato de la plataforma guardado desde el panel central. Siempre se lee de la base central,
 * también cuando la petición es de un cliente.
 *
 * @property string $key
 * @property string $value
 * @property CarbonImmutable|null $updated_at
 */
class PlatformSetting extends Model
{
    use CentralConnection;

    public const FACTURALO_TOKEN = 'facturalo_user_token';

    public const APIPERU_TOKEN = 'apiperu_token';

    public const WHATSAPP_TOKEN = 'whatsapp_token';

    public const CLAVES = [self::FACTURALO_TOKEN, self::APIPERU_TOKEN, self::WHATSAPP_TOKEN];

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'value'];

    protected $hidden = ['value'];

    protected function casts(): array
    {
        return [
            'value' => 'encrypted',
        ];
    }
}
