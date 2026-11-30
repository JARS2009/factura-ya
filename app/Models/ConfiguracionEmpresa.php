<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $empresa_id
 * @property string|null $sol_usuario
 * @property string|null $sol_clave
 * @property string|null $client_id
 * @property string|null $client_secret
 * @property string|null $client_id_gre
 * @property string|null $client_secret_gre
 * @property string|null $certificado_path
 * @property string|null $certificado_password
 * @property string $tipo_envio
 * @property bool $fe_activo
 * @property bool $guia_activo
 * @property string $igv
 * @property string $tipo_documento_emisor
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ConfiguracionEmpresa extends Model
{
    protected $table = 'configuracion_empresa';

    protected $fillable = [
        'empresa_id',
        'sol_usuario',
        'sol_clave',
        'client_id',
        'client_secret',
        'client_id_gre',
        'client_secret_gre',
        'certificado_path',
        'certificado_password',
        'tipo_envio',
        'fe_activo',
        'guia_activo',
        'igv',
        'tipo_documento_emisor',
    ];

    protected $hidden = [
        'sol_clave',
        'client_secret',
        'client_secret_gre',
        'certificado_password',
        'certificado_path',
    ];

    protected $appends = [
        'has_sol_clave',
        'has_client_secret',
        'has_client_secret_gre',
        'has_certificado_password',
        'has_certificado',
    ];

    protected function casts(): array
    {
        return [
            'fe_activo' => 'boolean',
            'guia_activo' => 'boolean',
            'sol_clave' => 'encrypted',
            'client_secret' => 'encrypted',
            'client_secret_gre' => 'encrypted',
            'certificado_password' => 'encrypted',
        ];
    }

    public function getHasSolClaveAttribute(): bool
    {
        return ! empty($this->attributes['sol_clave']);
    }

    public function getHasClientSecretAttribute(): bool
    {
        return ! empty($this->attributes['client_secret']);
    }

    public function getHasClientSecretGreAttribute(): bool
    {
        return ! empty($this->attributes['client_secret_gre']);
    }

    public function getHasCertificadoPasswordAttribute(): bool
    {
        return ! empty($this->attributes['certificado_password']);
    }

    public function getHasCertificadoAttribute(): bool
    {
        return ! empty($this->attributes['certificado_path']);
    }

    /** @return BelongsTo<Empresa, $this> */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }
}
