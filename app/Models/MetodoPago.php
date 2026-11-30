<?php

namespace App\Models;

use Database\Factories\MetodoPagoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Catálogo del tenant: visible en todas sus empresas y sucursales.
 *
 * @property int $id
 * @property string $nombre
 * @property string $tipo
 * @property bool $requiere_referencia
 * @property bool $requiere_comprobante_electronico
 * @property bool $is_active
 */
class MetodoPago extends Model
{
    /** @use HasFactory<MetodoPagoFactory> */
    use HasFactory, SoftDeletes;

    public const TIPOS = ['efectivo', 'tarjeta', 'billetera_digital', 'transferencia', 'otro'];

    protected $table = 'metodos_pago';

    protected $fillable = [
        'nombre',
        'tipo',
        'requiere_referencia',
        'requiere_comprobante_electronico',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'requiere_referencia' => 'boolean',
            'requiere_comprobante_electronico' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
