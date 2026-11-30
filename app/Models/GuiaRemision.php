<?php

namespace App\Models;

use App\Contracts\BelongsToSucursal;
use Database\Factories\GuiaRemisionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Guía de remisión electrónica de remitente. No se edita ni se borra una vez emitida.
 *
 * @property int $id
 * @property int $empresa_id
 * @property int $sucursal_id
 * @property int|null $comprobante_id
 * @property string $clave_emision
 * @property string $serie
 * @property int $correlativo
 * @property Carbon $fecha_emision
 * @property Carbon $fecha_traslado
 * @property string $destinatario_numero_documento
 * @property string $destinatario_nombre
 * @property string $motivo_traslado
 * @property string $modalidad
 * @property string $peso_total
 * @property array<string, mixed> $datos_emision
 * @property string $metodo_emision
 * @property string $entorno
 * @property string $estado
 * @property string $nombre_archivo
 * @property string|null $ticket
 * @property string|null $sunat_codigo
 * @property string|null $sunat_mensaje
 * @property array<int, string>|null $sunat_notas
 * @property string|null $xml_path
 * @property string|null $cdr_path
 * @property string|null $hash
 * @property string|null $contenido_qr
 * @property string|null $facturalo_documento_id
 * @property-read string $numero
 */
class GuiaRemision extends Model implements BelongsToSucursal
{
    /** @use HasFactory<GuiaRemisionFactory> */
    use HasFactory;

    protected $table = 'guias_remision';

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'fecha_emision' => 'datetime',
            'fecha_traslado' => 'date',
            'correlativo' => 'integer',
            'datos_emision' => 'array',
            'sunat_notas' => 'array',
            'peso_total' => 'decimal:3',
            'enviando_desde' => 'datetime',
            'respondido_at' => 'datetime',
        ];
    }

    public function getOwnerSucursalId(): int
    {
        return (int) $this->sucursal_id;
    }

    public function getNumeroAttribute(): string
    {
        return sprintf('%s-%08d', $this->serie, $this->correlativo);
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

    /** @return BelongsTo<Comprobante, $this> */
    public function comprobante(): BelongsTo
    {
        return $this->belongsTo(Comprobante::class);
    }
}
