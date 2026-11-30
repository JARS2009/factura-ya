<?php

declare(strict_types=1);

use App\Models\Tenant;
use App\Services\Tenant\TenantCacheBootstrapper;
use Database\Seeders\TenantDatabaseSeeder;
use Stancl\Tenancy\Bootstrappers\DatabaseTenancyBootstrapper;
use Stancl\Tenancy\Bootstrappers\FilesystemTenancyBootstrapper;
use Stancl\Tenancy\Bootstrappers\QueueTenancyBootstrapper;
use Stancl\Tenancy\Database\Models\Domain;
use Stancl\Tenancy\TenantDatabaseManagers\MySQLDatabaseManager;
use Stancl\Tenancy\TenantDatabaseManagers\PostgreSQLDatabaseManager;
use Stancl\Tenancy\TenantDatabaseManagers\SQLiteDatabaseManager;
use Stancl\Tenancy\UUIDGenerator;

$centralDomain = env('CENTRAL_DOMAIN', 'factura.johan');
$adminDomain = env('ADMIN_DOMAIN', 'admin.'.$centralDomain);

return [
    'tenant_model' => Tenant::class,
    'id_generator' => UUIDGenerator::class,

    'domain_model' => Domain::class,

    /** Dominio raíz: los tenants viven en {subdominio}.CENTRAL_DOMAIN. */
    'central_domain' => $centralDomain,

    /** Dominio del panel global de administración de tenants. */
    'admin_domain' => $adminDomain,

    'central_domains' => array_values(array_unique(array_filter([
        $centralDomain,
        $adminDomain,
        '127.0.0.1',
        'localhost',
    ]))),

    'bootstrappers' => [
        DatabaseTenancyBootstrapper::class,
        // Reemplaza a CacheTenancyBootstrapper, que no funciona con el driver `database`.
        TenantCacheBootstrapper::class,
        FilesystemTenancyBootstrapper::class,
        QueueTenancyBootstrapper::class,
    ],

    'database' => [
        'central_connection' => env('DB_CONNECTION', 'pgsql'),

        'template_tenant_connection' => null,

        'prefix' => env('TENANCY_DB_PREFIX', 'tenant_'),
        'suffix' => '',

        'managers' => [
            'sqlite' => SQLiteDatabaseManager::class,
            'mysql' => MySQLDatabaseManager::class,
            'pgsql' => PostgreSQLDatabaseManager::class,
        ],
    ],

    'filesystem' => [
        'suffix_base' => 'tenant',
        'disks' => [
            'local',
            'public',
        ],

        'root_override' => [
            'local' => '%storage_path%/app/',
            'public' => '%storage_path%/app/public/',
        ],

        'suffix_storage_path' => true,

        'asset_helper_tenancy' => false,
    ],

    'redis' => [
        'prefix_base' => 'tenant',
        'prefixed_connections' => [],
    ],

    // Sin UniversalRoutes: el tenant se inicializa con el middleware global InitializeTenancyForTenantHosts.
    'features' => [],

    'migration_parameters' => [
        '--force' => true,
        '--path' => [database_path('migrations/tenant')],
        '--realpath' => true,
    ],

    'seeder_parameters' => [
        '--class' => TenantDatabaseSeeder::class,
        '--force' => true,
    ],
];
