<?php

namespace App\Models;

use Database\Factories\ProductoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Catálogo del tenant: visible en todas sus empresas y sucursales.
 *
 * @property int $id
 * @property string|null $codigo
 * @property string $nombre
 * @property string|null $descripcion
 * @property string|null $categoria
 * @property string $unidad_medida
 * @property string $tipo_afectacion_igv
 * @property string $precio_venta
 * @property bool $is_active
 * @property bool $impuesto_bolsa
 * @property string|null $codigo_detraccion
 */
class Producto extends Model
{
    /** @use HasFactory<ProductoFactory> */
    use HasFactory, SoftDeletes;

    /** Unidades del catálogo 03 de SUNAT que ofrece el formulario. */
    public const UNIDADES_MEDIDA = ['NIU', 'ZZ', 'KGM', 'GRM', 'LTR', 'MLT', 'MTR', 'MTK', 'MTQ', 'BX', 'PK', 'DZN', 'GLL', 'BO', 'HUR'];

    /** Catálogo 07 de SUNAT: 10 gravado, 20 exonerado, 30 inafecto. */
    public const AFECTACIONES_IGV = ['10', '20', '30'];

    protected $table = 'productos';

    protected $fillable = [
        'codigo',
        'nombre',
        'descripcion',
        'categoria',
        'unidad_medida',
        'tipo_afectacion_igv',
        'precio_venta',
        'is_active',
        'impuesto_bolsa',
        'codigo_detraccion',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'precio_venta' => 'decimal:2',
            'is_active' => 'boolean',
            'impuesto_bolsa' => 'boolean',
        ];
    }
}
