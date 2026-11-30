<?php

namespace App\Models;

use App\Contracts\BelongsToSucursal;
use App\Services\Tenant\TenantPlanService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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

    public const TIPO_GUIA_REMISION = 'GUIA_REMISION';

    public const TIPO_NOTA_CREDITO = 'NOTA_CREDITO';

    public const TIPO_NOTA_DEBITO = 'NOTA_DEBITO';

    public const TIPOS_COMPROBANTE = [
        self::TIPO_BOLETA,
        self::TIPO_FACTURA,
        self::TIPO_NOTA_VENTA,
        self::TIPO_GUIA_REMISION,
        self::TIPO_NOTA_CREDITO,
        self::TIPO_NOTA_DEBITO,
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
     * Reserva el correlativo a usar. Las boletas y facturas descuentan además de la bolsa de
     * comprobantes del cliente; si la emisión se revierte, se revierten ambos.
     *
     * @throws ValidationException cuando la bolsa está agotada
     */
    public function incrementNumber(): int
    {
        return DB::transaction(function (): int {
            $tenant = tenant();

            if ($tenant instanceof Tenant && in_array($this->tipo_documento, TenantPlanService::TIPOS_CON_CUOTA, true)) {
                app(TenantPlanService::class)->consumirComprobante($tenant);
            }

            return $this->reservarNumero();
        });
    }

    /** Incrementa el correlativo de forma atómica. */
    private function reservarNumero(): int
    {
        $currentNumber = $this->numero_actual;

        $affected = static::where('id', $this->id)
            ->where('numero_actual', $currentNumber)
            ->update(['numero_actual' => $currentNumber + 1]);

        if ($affected === 0) {
            $this->refresh();

            return $this->reservarNumero();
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
