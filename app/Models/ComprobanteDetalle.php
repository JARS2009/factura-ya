<?php

namespace App\Models;

use App\Contracts\BelongsToSucursal;
use Database\Factories\ComprobanteDetalleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $comprobante_id
 * @property int|null $producto_id
 * @property string|null $codigo
 * @property string $descripcion
 * @property string $unidad_medida
 * @property string $cantidad
 * @property string $precio_unitario
 * @property string $descuento
 * @property string $tipo_afectacion_igv
 * @property bool $impuesto_bolsa
 * @property string $mto_valor_venta
 * @property string $mto_igv
 * @property string $mto_icbper
 * @property string $total
 * @property-read Comprobante $comprobante
 */
class ComprobanteDetalle extends Model implements BelongsToSucursal
{
    /** @use HasFactory<ComprobanteDetalleFactory> */
    use HasFactory;

    protected $table = 'comprobante_detalles';

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:3',
            'precio_unitario' => 'decimal:2',
            'descuento' => 'decimal:2',
            'impuesto_bolsa' => 'boolean',
            'mto_valor_venta' => 'decimal:2',
            'mto_igv' => 'decimal:2',
            'mto_icbper' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function getOwnerSucursalId(): int
    {
        return (int) $this->comprobante->sucursal_id;
    }

    /** @return BelongsTo<Comprobante, $this> */
    public function comprobante(): BelongsTo
    {
        return $this->belongsTo(Comprobante::class);
    }
}
