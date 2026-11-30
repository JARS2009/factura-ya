<?php

namespace App\Models;

use App\Contracts\BelongsToSucursal;
use Database\Factories\ComprobanteFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Boleta o factura electrónica. No se edita ni se borra una vez emitida.
 *
 * @property int $id
 * @property int $empresa_id
 * @property int $sucursal_id
 * @property int|null $serie_id
 * @property int|null $user_id
 * @property int|null $cliente_id
 * @property int|null $metodo_pago_id
 * @property string $clave_emision
 * @property string $tipo_documento 01 factura, 03 boleta
 * @property string $serie
 * @property int $correlativo
 * @property Carbon $fecha_emision
 * @property Carbon|null $fecha_vencimiento
 * @property string $tipo_operacion
 * @property string $moneda
 * @property string|null $tipo_cambio
 * @property string $forma_pago
 * @property string|null $referencia_pago
 * @property string $cliente_tipo_documento
 * @property string $cliente_numero_documento
 * @property string $cliente_nombre
 * @property string|null $cliente_direccion
 * @property string $mto_oper_gravadas
 * @property string $mto_oper_exoneradas
 * @property string $mto_oper_inafectas
 * @property string $mto_oper_gratuitas
 * @property string $mto_igv
 * @property string $mto_igv_gratuitas
 * @property string $mto_icbper
 * @property string $mto_descuento_global
 * @property string $mto_imp_venta
 * @property string $detraccion_monto
 * @property string|null $detraccion_codigo
 * @property array<string, mixed> $datos_emision
 * @property string $metodo_emision
 * @property string $entorno
 * @property string $estado
 * @property string $nombre_archivo
 * @property string|null $sunat_codigo
 * @property string|null $sunat_mensaje
 * @property array<int, string>|null $sunat_notas
 * @property string|null $xml_path
 * @property string|null $cdr_path
 * @property string|null $hash
 * @property string|null $facturalo_documento_id
 * @property Carbon|null $enviando_desde
 * @property Carbon|null $respondido_at
 * @property int|null $comprobante_afectado_id
 * @property string|null $motivo_codigo
 * @property string|null $motivo_descripcion
 * @property-read string $numero
 * @property-read Comprobante|null $comprobanteAfectado
 */
class Comprobante extends Model implements BelongsToSucursal
{
    /** @use HasFactory<ComprobanteFactory> */
    use HasFactory;

    public const TIPO_FACTURA = '01';

    public const TIPO_BOLETA = '03';

    public const TIPO_NOTA_CREDITO = '07';

    public const TIPO_NOTA_DEBITO = '08';

    /** Nombre de cada tipo de documento (catálogo 01). */
    public const NOMBRES = ['01' => 'FACTURA', '03' => 'BOLETA', '07' => 'NOTA DE CRÉDITO', '08' => 'NOTA DE DÉBITO'];

    public const ESTADO_PENDIENTE = 'pendiente';

    public const ESTADO_ACEPTADO = 'aceptado';

    public const ESTADO_RECHAZADO = 'rechazado';

    public const ESTADO_ANULADO = 'anulado';

    public const FORMA_CONTADO = 'contado';

    public const FORMA_CREDITO = 'credito';

    protected $table = 'comprobantes';

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'fecha_emision' => 'datetime',
            'fecha_vencimiento' => 'date',
            'correlativo' => 'integer',
            'datos_emision' => 'array',
            'sunat_notas' => 'array',
            'enviando_desde' => 'datetime',
            'respondido_at' => 'datetime',
            'mto_oper_gravadas' => 'decimal:2',
            'mto_oper_exoneradas' => 'decimal:2',
            'mto_oper_inafectas' => 'decimal:2',
            'mto_oper_gratuitas' => 'decimal:2',
            'mto_igv' => 'decimal:2',
            'mto_icbper' => 'decimal:2',
            'mto_descuento_global' => 'decimal:2',
            'mto_imp_venta' => 'decimal:2',
            'detraccion_monto' => 'decimal:2',
        ];
    }

    public function getOwnerSucursalId(): int
    {
        return (int) $this->sucursal_id;
    }

    /** Ej. B001-00000001 */
    public function getNumeroAttribute(): string
    {
        return sprintf('%s-%08d', $this->serie, $this->correlativo);
    }

    public function esFactura(): bool
    {
        return $this->tipo_documento === self::TIPO_FACTURA;
    }

    public function esNota(): bool
    {
        return in_array($this->tipo_documento, [self::TIPO_NOTA_CREDITO, self::TIPO_NOTA_DEBITO], true);
    }

    public function tieneBajaEnCurso(): bool
    {
        return $this->voidedDetails->contains(fn (VoidedDetail $detalle): bool => in_array(
            $detalle->voidedDocument?->status,
            [VoidedDocument::STATUS_PENDING, VoidedDocument::STATUS_PROCESSING],
            true,
        ));
    }

    public function nombreTipo(): string
    {
        return self::NOMBRES[$this->tipo_documento] ?? 'COMPROBANTE';
    }

    /** @return BelongsTo<Comprobante, $this> */
    public function comprobanteAfectado(): BelongsTo
    {
        return $this->belongsTo(self::class, 'comprobante_afectado_id');
    }

    /**
     * Notas de crédito y débito que modifican este comprobante.
     *
     * @return HasMany<Comprobante, $this>
     */
    public function notas(): HasMany
    {
        return $this->hasMany(self::class, 'comprobante_afectado_id');
    }

    /** @param Builder<Comprobante> $query */
    public function scopePendientes(Builder $query): void
    {
        $query->where('estado', self::ESTADO_PENDIENTE);
    }

    /** @return HasMany<ComprobanteDetalle, $this> */
    public function detalles(): HasMany
    {
        return $this->hasMany(ComprobanteDetalle::class)->orderBy('id');
    }

    /** @return BelongsTo<Empresa, $this> */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class)->withTrashed();
    }

    /** @return BelongsTo<Sucursal, $this> */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class)->withTrashed();
    }

    /** @return BelongsTo<MetodoPago, $this> */
    public function metodoPago(): BelongsTo
    {
        return $this->belongsTo(MetodoPago::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @return HasMany<VoidedDetail, $this> */
    public function voidedDetails(): HasMany
    {
        return $this->hasMany(VoidedDetail::class);
    }
}
