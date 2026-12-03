<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * Clave de IA de la plataforma (central). Se usan por prioridad; la agotada se salta hasta
 * `agotada_hasta`. La clave va cifrada y nunca se envía al navegador.
 *
 * @property int $id
 * @property string $nombre
 * @property string $proveedor
 * @property string|null $base_url
 * @property string $modelo
 * @property string $api_key
 * @property int $prioridad
 * @property bool $activo
 * @property CarbonImmutable|null $agotada_hasta
 * @property CarbonImmutable|null $uso_fecha
 * @property int $consultas_hoy
 * @property int $tokens_hoy
 * @property int $consultas_total
 * @property int $tokens_total
 * @property CarbonImmutable|null $ultimo_uso_at
 * @property string|null $ultimo_error
 * @property CarbonImmutable|null $ultimo_error_at
 */
class IaApiKey extends Model
{
    use CentralConnection;

    protected $table = 'ia_api_keys';

    public const PROVEEDORES = ['gemini', 'openai'];

    protected $fillable = [
        'nombre', 'proveedor', 'base_url', 'modelo', 'api_key', 'prioridad', 'activo',
        'agotada_hasta', 'uso_fecha', 'consultas_hoy', 'tokens_hoy', 'consultas_total', 'tokens_total',
        'ultimo_uso_at', 'ultimo_error', 'ultimo_error_at',
    ];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'activo' => 'boolean',
            'agotada_hasta' => 'datetime',
            'uso_fecha' => 'date',
            'ultimo_uso_at' => 'datetime',
            'ultimo_error_at' => 'datetime',
        ];
    }

    /**
     * Activas y no agotadas, en el orden en que se deben probar.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeDisponibles(Builder $query): Builder
    {
        return $query->where('activo', true)
            ->where(fn (Builder $q) => $q->whereNull('agotada_hasta')->orWhere('agotada_hasta', '<=', now()))
            ->orderBy('prioridad')
            ->orderBy('id');
    }

    /** Clave enmascarada para mostrar en pantalla. */
    public function claveVisible(): string
    {
        $clave = (string) $this->api_key;

        return strlen($clave) <= 8 ? '••••' : substr($clave, 0, 4).'••••'.substr($clave, -4);
    }

    public function registrarUso(int $tokens): void
    {
        $hoy = now()->toDateString();
        $mismoDia = $this->uso_fecha?->toDateString() === $hoy;

        $this->forceFill([
            'uso_fecha' => $hoy,
            'consultas_hoy' => ($mismoDia ? $this->consultas_hoy : 0) + 1,
            'tokens_hoy' => ($mismoDia ? $this->tokens_hoy : 0) + $tokens,
            'consultas_total' => $this->consultas_total + 1,
            'tokens_total' => $this->tokens_total + $tokens,
            'ultimo_uso_at' => now(),
        ])->save();
    }

    public function registrarError(string $mensaje, ?DateTimeInterface $agotadaHasta = null): void
    {
        $this->forceFill([
            'ultimo_error' => mb_strimwidth($mensaje, 0, 1000, '…'),
            'ultimo_error_at' => now(),
            'agotada_hasta' => $agotadaHasta ?? $this->agotada_hasta,
        ])->save();
    }
}
