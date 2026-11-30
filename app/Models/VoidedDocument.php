<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Anulación enviada a SUNAT: comunicación de baja (RA), resumen diario (RC) o por PSE.
 *
 * @property int $id
 * @property int $empresa_id
 * @property string $identifier
 * @property Carbon $reference_date
 * @property string $correlativo
 * @property string $entorno
 * @property string $metodo_emision
 * @property string $status
 * @property string|null $ticket_sunat
 * @property string|null $xml_path
 * @property string|null $cdr_path
 * @property string|null $cdr_code
 * @property string|null $cdr_description
 * @property string|null $error_message
 * @property int $total_comprobantes
 * @property int $attempts
 * @property string|null $facturalo_documento_id
 * @property Carbon|null $sent_at
 * @property Carbon|null $processed_at
 */
class VoidedDocument extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_ERROR = 'error';

    protected $table = 'voided_documents';

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'reference_date' => 'date',
            'total_comprobantes' => 'integer',
            'attempts' => 'integer',
            'sent_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Empresa, $this> */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class)->withTrashed();
    }

    /** @return HasMany<VoidedDetail, $this> */
    public function details(): HasMany
    {
        return $this->hasMany(VoidedDetail::class);
    }

    /**
     * Siguiente identificador del día: RA para comunicaciones de baja, RC para resúmenes.
     *
     * @return array{identifier: string, correlativo: string}
     */
    public static function generarIdentifier(int $empresaId, string $entorno, string $fecha, string $prefijo = 'RA'): array
    {
        $base = $prefijo.'-'.str_replace('-', '', $fecha).'-';

        $ultimo = static::query()
            ->where('empresa_id', $empresaId)
            ->where('entorno', $entorno)
            ->whereLike('identifier', "{$base}%")
            ->max('correlativo');

        $correlativo = str_pad((string) ((int) $ultimo + 1), 3, '0', STR_PAD_LEFT);

        return ['identifier' => $base.$correlativo, 'correlativo' => $correlativo];
    }
}
