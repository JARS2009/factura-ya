<?php

namespace App\Models;

use Database\Factories\ClienteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Catálogo del tenant: visible en todas sus empresas y sucursales.
 *
 * @property int $id
 * @property string $tipo_documento
 * @property string|null $numero_documento
 * @property string $nombre
 * @property string|null $direccion
 * @property string|null $telefono
 * @property string|null $email
 * @property bool $is_active
 */
class Cliente extends Model
{
    /** @use HasFactory<ClienteFactory> */
    use HasFactory, SoftDeletes;

    public const DOC_SIN_DOCUMENTO = '0';

    public const DOC_DNI = '1';

    public const DOC_CARNET_EXTRANJERIA = '4';

    public const DOC_RUC = '6';

    public const DOC_PASAPORTE = '7';

    public const TIPOS_DOCUMENTO = [self::DOC_DNI, self::DOC_RUC, self::DOC_CARNET_EXTRANJERIA, self::DOC_PASAPORTE, self::DOC_SIN_DOCUMENTO];

    protected $table = 'clientes';

    protected $fillable = [
        'tipo_documento',
        'numero_documento',
        'nombre',
        'direccion',
        'telefono',
        'email',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
