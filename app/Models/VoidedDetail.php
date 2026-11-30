<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Comprobante incluido en una comunicación de baja.
 *
 * @property int $id
 * @property int $voided_document_id
 * @property int $comprobante_id
 * @property string $tipo_doc
 * @property string $serie
 * @property int $correlativo
 * @property string $motivo_baja
 */
class VoidedDetail extends Model
{
    protected $table = 'voided_details';

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'correlativo' => 'integer',
        ];
    }

    /** @return BelongsTo<VoidedDocument, $this> */
    public function voidedDocument(): BelongsTo
    {
        return $this->belongsTo(VoidedDocument::class);
    }

    /** @return BelongsTo<Comprobante, $this> */
    public function comprobante(): BelongsTo
    {
        return $this->belongsTo(Comprobante::class);
    }
}
