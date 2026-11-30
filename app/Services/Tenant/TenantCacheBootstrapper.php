<?php

namespace App\Services\Tenant;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Cache;
use Stancl\Tenancy\Contracts\TenancyBootstrapper;
use Stancl\Tenancy\Contracts\Tenant;

/**
 * Aísla el caché por tenant con cualquier driver, incluido `database`.
 *
 * El CacheTenancyBootstrapper de stancl/tenancy usa etiquetas (tags), que los drivers
 * `database` y `file` no soportan. Aquí se vuelven a crear los stores después de cambiar
 * de conexión (el store `database` queda apuntando a la base del tenant) y se les agrega
 * un prefijo por tenant (para stores compartidos como Redis).
 */
class TenantCacheBootstrapper implements TenancyBootstrapper
{
    private ?string $centralPrefix = null;

    public function __construct(private readonly Application $app) {}

    public function bootstrap(Tenant $tenant): void
    {
        $this->centralPrefix ??= (string) config('cache.prefix');

        $this->usePrefix($this->centralPrefix.'tenant_'.$tenant->getTenantKey().'-');
    }

    public function revert(): void
    {
        if ($this->centralPrefix !== null) {
            $this->usePrefix($this->centralPrefix);
        }
    }

    private function usePrefix(string $prefix): void
    {
        config(['cache.prefix' => $prefix]);

        Cache::forgetDriver(array_keys((array) config('cache.stores')));
        $this->app->forgetInstance('cache.store');
    }
}
