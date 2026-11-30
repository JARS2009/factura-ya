<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Domain;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

/**
 * Cliente del sistema. Cada tenant tiene su propia base de datos y subdominio.
 *
 * @property string $id
 * @property string|null $name
 * @property string|null $email
 * @property bool $is_active
 * @property CarbonImmutable|null $expires_at Último día con acceso. Null = no vence.
 * @property int|null $max_users Null = sin límite.
 * @property int|null $max_companies Null = sin límite.
 * @property int|null $max_documents Bolsa de boletas y facturas. Null = ilimitado.
 * @property array<string, mixed> $data
 */
class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains;

    /**
     * @return array<int, string>
     */
    public static function getCustomColumns(): array
    {
        return [
            'id',
            'name',
            'email',
            'is_active',
            'expires_at',
            'max_users',
            'max_companies',
            'max_documents',
        ];
    }

    /** @return HasMany<Domain, $this> */
    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class, 'tenant_id');
    }

    /** El cliente conserva el acceso durante todo el día de vencimiento. */
    public function estaVencido(): bool
    {
        return $this->expires_at !== null && $this->expires_at->lt(today());
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'expires_at' => 'date:Y-m-d',
            'max_users' => 'integer',
            'max_companies' => 'integer',
            'max_documents' => 'integer',
        ];
    }
}
