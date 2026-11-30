<?php

namespace App\Models;

use App\Contracts\BelongsToSucursal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $sucursal_id
 * @property string $tipo_documento
 * @property string $codigo_serie
 * @property int $numero_actual
 * @property string $estado
 * @property bool $imprimir_automatico
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Serie extends Model implements BelongsToSucursal
{
    protected $table = 'series';

    public const TIPO_NOTA_VENTA = 'NOTA_VENTA';

    public const TIPO_BOLETA = 'BOLETA';

    public const TIPO_FACTURA = 'FACTURA';

    public const TIPOS_COMPROBANTE = [
        self::TIPO_NOTA_VENTA,
        self::TIPO_BOLETA,
        self::TIPO_FACTURA,
    ];

    protected $fillable = [
        'sucursal_id',
        'tipo_documento',
        'codigo_serie',
        'numero_actual',
        'estado',
        'imprimir_automatico',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'imprimir_automatico' => 'boolean',
        ];
    }

    public function getOwnerSucursalId(): int
    {
        return (int) $this->sucursal_id;
    }

    /** @return BelongsTo<Sucursal, $this> */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    /**
     * Incrementa el número correlativo de forma atómica y retorna el número que se debe usar.
     */
    public function incrementNumber(): int
    {
        $currentNumber = $this->numero_actual;

        $affected = static::where('id', $this->id)
            ->where('numero_actual', $currentNumber)
            ->update(['numero_actual' => $currentNumber + 1]);

        if ($affected === 0) {
            $this->refresh();

            return $this->incrementNumber();
        }

        $this->numero_actual = $currentNumber + 1;

        return $currentNumber;
    }

    /** Número formateado, ej. B001-00000001 */
    public function getFormattedNumber(): string
    {
        return sprintf('%s-%08d', $this->codigo_serie, $this->numero_actual);
    }
}
