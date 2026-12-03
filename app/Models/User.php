<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * Usuario de la base central (administrador de la plataforma) o de la base de un tenant.
 * `role_id` y `num_doc` solo existen en las bases de los tenants.
 *
 * @property int $id
 * @property int|null $role_id
 * @property string $name
 * @property string|null $num_doc
 * @property string|null $telefono Con código de país, solo dígitos.
 * @property Carbon|null $whatsapp_conectado_at
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property bool $is_active
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['role_id', 'name', 'num_doc', 'telefono', 'email', 'password', 'is_active'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, SoftDeletes, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'whatsapp_conectado_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsToMany<Empresa, $this> */
    public function empresas(): BelongsToMany
    {
        return $this->belongsToMany(Empresa::class, 'empresa_user')->withTimestamps();
    }

    /** @return BelongsToMany<Sucursal, $this> */
    public function sucursales(): BelongsToMany
    {
        return $this->belongsToMany(Sucursal::class, 'sucursal_user')->withTimestamps();
    }

    public function isSuperAdmin(): bool
    {
        return $this->role?->slug === Role::SUPER_ADMIN;
    }

    public function isAdministrador(): bool
    {
        return $this->role?->slug === Role::ADMINISTRADOR;
    }

    public function isOperador(): bool
    {
        return $this->role?->slug === Role::OPERADOR;
    }

    /** True si el rol le da visibilidad total sobre todas las empresas y sucursales. */
    public function veeTodoElTenant(): bool
    {
        return $this->isSuperAdmin();
    }

    /** El super admin gestiona cualquier empresa; el administrador, solo las que tiene asignadas. */
    public function puedeGestionarEmpresa(Empresa|int|null $empresa): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $empresaId = $empresa instanceof Empresa ? $empresa->id : $empresa;

        return $empresaId !== null
            && $this->isAdministrador()
            && $this->empresas()->whereKey($empresaId)->exists();
    }
}
