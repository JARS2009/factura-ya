<?php

namespace App\Models;

use Database\Factories\EmpresaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $nombre
 * @property string|null $razon_social
 * @property string $ruc
 * @property string|null $direccion
 * @property string|null $telefono
 * @property string|null $email
 * @property string|null $logo
 * @property string $moneda_principal
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read string|null $logo_url
 */
class Empresa extends Model
{
    /** @use HasFactory<EmpresaFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'nombre',
        'razon_social',
        'ruc',
        'direccion',
        'telefono',
        'email',
        'logo',
        'moneda_principal',
        'is_active',
    ];

    protected $appends = ['logo_url'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return HasOne<ConfiguracionEmpresa, $this> */
    public function configuracion(): HasOne
    {
        return $this->hasOne(ConfiguracionEmpresa::class);
    }

    /** @return HasMany<Sucursal, $this> */
    public function sucursales(): HasMany
    {
        return $this->hasMany(Sucursal::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'empresa_user')->withTimestamps();
    }

    public function getLogoUrlAttribute(): ?string
    {
        if (! $this->logo) {
            return null;
        }

        // El disco public es por tenant: se sirve por la ruta tenant.media (no por /storage).
        if (tenancy()->initialized) {
            // Se añade /file para que nginx no intercepte la URL como archivo estático (.png) y la sirva Laravel.
            return route('tenant.media', ['path' => $this->logo], false);
        }

        return Storage::disk('public')->url($this->logo);
    }
}
