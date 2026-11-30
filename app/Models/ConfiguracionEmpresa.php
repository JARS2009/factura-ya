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
 * @property string $metodo_emision certificado | pse
 * @property string|null $cuenta_detraccion
 * @property string|null $facturalo_empresa_id
 * @property string|null $facturalo_token_demo
 * @property string|null $facturalo_token_produccion
 * @property string|null $facturalo_webhook_secret_demo
 * @property string|null $facturalo_webhook_secret_produccion
 * @property string|null $facturalo_pse_estado
 * @property string|null $facturalo_pse_mensaje
 * @property Carbon|null $facturalo_pse_fecha_inicio
 * @property Carbon|null $facturalo_pse_solicitado_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ConfiguracionEmpresa extends Model
{
    public const METODO_CERTIFICADO = 'certificado';

    public const METODO_PSE = 'pse';

    public const ENVIO_BETA = 'beta';

    public const ENVIO_PRODUCCION = 'produccion';

    public const PSE_PROCESANDO = 'procesando';

    public const PSE_ERROR = 'error';

    public const PSE_ESTADOS_VIGENTES = ['vinculado', 'ya_vigente'];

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
        'metodo_emision',
        'cuenta_detraccion',
        'facturalo_empresa_id',
        'facturalo_token_demo',
        'facturalo_token_produccion',
        'facturalo_webhook_secret_demo',
        'facturalo_webhook_secret_produccion',
        'facturalo_pse_estado',
        'facturalo_pse_mensaje',
        'facturalo_pse_fecha_inicio',
        'facturalo_pse_solicitado_at',
    ];

    protected $hidden = [
        'sol_clave',
        'client_secret',
        'client_secret_gre',
        'certificado_password',
        'certificado_path',
        'facturalo_token_demo',
        'facturalo_token_produccion',
        'facturalo_webhook_secret_demo',
        'facturalo_webhook_secret_produccion',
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
            'facturalo_token_demo' => 'encrypted',
            'facturalo_token_produccion' => 'encrypted',
            'facturalo_webhook_secret_demo' => 'encrypted',
            'facturalo_webhook_secret_produccion' => 'encrypted',
            'facturalo_pse_fecha_inicio' => 'date',
            'facturalo_pse_solicitado_at' => 'datetime',
        ];
    }

    public function usaPse(): bool
    {
        return $this->metodo_emision === self::METODO_PSE;
    }

    /** Facturalo distingue el entorno por el token: `beta` usa el de pruebas (demo). */
    public function tokenFacturalo(string $entorno): ?string
    {
        return $entorno === self::ENVIO_PRODUCCION ? $this->facturalo_token_produccion : $this->facturalo_token_demo;
    }

    public function webhookSecretFacturalo(string $entorno): ?string
    {
        return $entorno === self::ENVIO_PRODUCCION
            ? $this->facturalo_webhook_secret_produccion
            : $this->facturalo_webhook_secret_demo;
    }

    /** SUNAT solo admite emitir por el PSE desde la fecha de inicio del alta. */
    public function pseVigente(): bool
    {
        if (! in_array($this->facturalo_pse_estado, self::PSE_ESTADOS_VIGENTES, true)) {
            return false;
        }

        if (! $this->facturalo_pse_fecha_inicio) {
            return $this->facturalo_pse_estado === 'ya_vigente';
        }

        return $this->facturalo_pse_fecha_inicio->toDateString() <= now('America/Lima')->toDateString();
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
